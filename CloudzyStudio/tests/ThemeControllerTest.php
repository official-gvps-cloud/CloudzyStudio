<?php

namespace Modules\Addons\CloudzyStudio\Tests;

use App\Services\ThemeManager;
use Illuminate\Container\Container;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory as Validator;
use Illuminate\Validation\ValidationException;
use Modules\Addons\CloudzyStudio\Http\Controllers\ThemeController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ThemeControllerTest extends TestCase
{
    private string $root;
    private Container $previous;
    private ?Application $previousFacadeApp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previous = Container::getInstance();
        $this->previousFacadeApp = Facade::getFacadeApplication();
        $this->root = sys_get_temp_dir().'/cz-theme-'.bin2hex(random_bytes(8));
        mkdir($this->root.'/themes/sample/css', 0700, true);
        file_put_contents($this->root.'/themes/sample/css/theme.css', 'body{}');
        $app = new Application($this->root);
        $app->useStoragePath($this->root.'/storage');
        $app->instance('files', new Filesystem());
        Facade::setFacadeApplication($app);
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstance('files');
        Facade::setFacadeApplication($this->previousFacadeApp);
        Container::setInstance($this->previous);
        (new Filesystem())->deleteDirectory($this->root);
        parent::tearDown();
    }

    private function admin(bool $full): void
    {
        $guard = $this->createStub(Guard::class);
        $guard->method('user')->willReturn((object) ['role' => (object) ['is_full_admin' => $full]]);
        $auth = $this->createMock(AuthFactory::class);
        $auth->expects(self::once())->method('guard')->with('admin')->willReturn($guard);
        app()->instance(AuthFactory::class, $auth);
    }

    public function test_confirmed_delete_still_requires_full_admin(): void
    {
        $this->admin(false);
        $manager = $this->createMock(ThemeManager::class);
        $manager->expects(self::never())->method('delete');
        $request = Request::create('/', 'POST', ['slug' => 'sample', 'confirm_delete' => '1']);
        try {
            (new ThemeController())->delete($request, $manager);
            self::fail('Expected access denied.');
        } catch (HttpException $error) {
            self::assertSame(403, $error->getStatusCode());
        }
    }

    public function test_full_admin_must_confirm_delete(): void
    {
        $this->admin(true);
        $manager = $this->createMock(ThemeManager::class);
        $manager->expects(self::never())->method('delete');
        $request = new class extends Request {
            public function validate(array $rules): array
            {
                $factory = new Validator(new Translator(new ArrayLoader(), 'en'));

                return $factory->make($this->all(), $rules)->validate();
            }
        };
        $request->merge(['slug' => 'sample', 'confirm_delete' => '0']);
        $this->expectException(ValidationException::class);
        (new ThemeController())->delete($request, $manager);
    }

    private function download(): BinaryFileResponse
    {
        $manager = $this->createStub(ThemeManager::class);
        $manager->method('getInstalled')->willReturn(['sample' => (object) ['version' => '2.0']]);

        return (new ThemeController())->download('sample', $manager);
    }

    public function test_overlapping_downloads_have_independent_private_files_and_cleanup(): void
    {
        $factory = $this->createMock(ResponseFactory::class);
        $factory->expects(self::exactly(2))->method('download')
            ->with(self::anything(), 'sample-v2.0.zip')
            ->willReturnCallback(fn ($path) => new BinaryFileResponse($path));
        app()->instance(ResponseFactory::class, $factory);
        $first = $this->download();
        $second = $this->download();
        $path = $first->getFile()->getPathname();
        $other = $second->getFile()->getPathname();
        self::assertNotSame($path, $other);
        self::assertSame(realpath(storage_path('app/private/cloudzy-downloads')), realpath(dirname($path)));
        if (PHP_OS_FAMILY !== 'Windows') {
            self::assertSame(0600, fileperms($path) & 0777);
        }
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path));
        self::assertSame('body{}', $zip->getFromName('sample/css/theme.css'));
        $zip->close();
        $abort = ignore_user_abort();
        ob_start();
        try {
            $first->sendContent();
            self::assertFileDoesNotExist($path);
            self::assertFileExists($other);
            $second->sendContent();
            self::assertFileDoesNotExist($other);
        } finally {
            ob_end_clean();
            ignore_user_abort((bool) $abort);
        }
    }

    public function test_failed_response_creation_removes_archive(): void
    {
        $factory = $this->createStub(ResponseFactory::class);
        $factory->method('download')->willThrowException(new \RuntimeException('response failed'));
        app()->instance(ResponseFactory::class, $factory);
        try {
            $this->download();
            self::fail('Expected response failure.');
        } catch (\RuntimeException $error) {
            self::assertSame('response failed', $error->getMessage());
        }
        self::assertSame([], glob(storage_path('app/private/cloudzy-downloads/*')));
    }
}
