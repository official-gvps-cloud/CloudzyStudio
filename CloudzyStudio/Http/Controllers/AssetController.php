<?php

namespace Modules\Addons\CloudzyStudio\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves the addon's own CSS/JS. Whitelisted files only, and the response is a
 * plain static asset - no data is read from the database.
 *
 * The files live in assets/css and assets/js; the URL is flat
 * (/cloudzy-studio/assets/admin.css), so each name is mapped to its
 * subdirectory here. A name with no file behind it is not whitelisted at all:
 * answering 404 for something we advertise only hides the mistake.
 */
class AssetController
{
    /**
     * File name => [Content-Type, subdirectory]. Public so a test can prove
     * every name has a file behind it.
     */
    public const ASSETS = [
        'admin.css' => ['text/css', 'css'],
        'builder.js' => ['application/javascript', 'js'],
        'page-builder.js' => ['application/javascript', 'js'],
        'page-builder-state.js' => ['application/javascript', 'js'],
        'page-canvas-style.js' => ['application/javascript', 'js'],
        'page-builder-tour.js' => ['application/javascript', 'js'],
        'page-template-operations.js' => ['application/javascript', 'js'],
        'page-canvas.css' => ['text/css', 'css'],
        'page-canvas.js' => ['application/javascript', 'js'],
        'emails.css' => ['text/css', 'css'],
        'email-templates.js' => ['application/javascript', 'js'],
        'site-pages.css' => ['text/css', 'css'],
        'site-pages.js' => ['application/javascript', 'js'],
    ];

    /**
     * Route constraint for the flat asset URL. It has to allow digits and
     * hyphens: page-builder.js used to 404 because the pattern only accepted
     * lowercase letters, so the Website tab never loaded its script.
     */
    public const ROUTE_PATTERN = '[a-z0-9-]+\.(css|js)';

    public function __invoke(string $asset): BinaryFileResponse
    {
        abort_unless(isset(self::ASSETS[$asset]), 404);

        [$type, $directory] = self::ASSETS[$asset];
        $path = dirname(__DIR__, 2).'/assets/'.$directory.'/'.$asset;
        abort_unless(is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => $type.'; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
