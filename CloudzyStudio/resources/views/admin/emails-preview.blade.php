{{--
    The safe preview document for the Studio Emails screen.

    Standalone on purpose: it is what the editor's sandboxed iframe loads
    (sandbox="" — no scripts can run even if something slipped through) and
    what the controller serves with a locked-down CSP.

    Everything dynamic is printed escaped ({{ }}) EXCEPT $doc['body_html']:
    that string is built by Support\EmailTemplates::renderCustomFrame(), which
    renders the body through Support\EmailBlocks (the same renderer the
    theme's emails/custom view uses) and escapes every value BEFORE it enters
    the string (unit-tested in tests/EmailTemplatesTest.php and
    tests/EmailBlocksTest.php).
--}}
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Preview — {{ $doc['name'] }}</title>
<style>
    body.czp{ margin:0; padding:24px 16px 40px; background:var(--czp-surface,#f5f7f9); color:var(--czp-ink,#171f2b);
        font-family:var(--czp-font, Arial, sans-serif); font-size:14px; line-height:1.5; }
    .czp-shell{ max-width:660px; margin:0 auto; display:flex; flex-direction:column; gap:14px; }
    .czp-brand{ display:flex; align-items:center; gap:10px; padding:2px 4px; }
    .czp-brand img{ max-height:28px; max-width:180px; object-fit:contain; }
    .czp-brand-name{ font-weight:700; font-size:16px; color:var(--czp-heading,#111822); }
    .czp-brand-tag{ font-size:11.5px; color:var(--czp-muted,#5a687c); }
    .czp-card{ background:var(--czp-card,#fff); border:1px solid var(--czp-line,#e0e4eb); border-radius:10px;
        box-shadow:0 1px 2px rgba(10,12,14,.04), 0 8px 24px rgba(10,12,14,.06); overflow:hidden; }
    .czp-env{ padding:14px 18px; display:flex; flex-direction:column; gap:6px; }
    .czp-row{ display:flex; gap:8px; font-size:12.5px; }
    .czp-row dt{ flex:0 0 72px; color:var(--czp-muted,#5a687c); margin:0; }
    .czp-row dd{ margin:0; overflow-wrap:anywhere; }
    .czp-subject{ font-weight:600; }
    .czp-pills{ display:flex; flex-wrap:wrap; gap:6px; padding:0 18px 12px; }
    .czp-pill{ display:inline-block; font-size:11px; font-weight:600; letter-spacing:.02em; padding:2px 9px;
        border-radius:999px; border:1px solid var(--czp-line,#e0e4eb); color:var(--czp-muted,#5a687c); }
    .czp-pill--custom{ background:var(--czp-primary-soft,#eaf1fb); border-color:transparent; color:var(--czp-primary-deep,#154284); }
    .czp-pill--warn{ background:#fef3c7; border-color:transparent; color:#92400e; }
    .czp-note{ margin:0; padding:12px 18px; font-size:12.5px; border-top:1px dashed var(--czp-line,#e0e4eb); color:var(--czp-muted,#5a687c); }
    .czp-note strong{ color:var(--czp-ink,#171f2b); }
    .czp-note--warn{ color:#92400e; }
    .czp-mail{ padding:22px 26px 30px; }
    .czp-mail pre{ white-space:pre-wrap; overflow-wrap:anywhere; font-family:inherit; font-size:13.5px; margin:0; }
    .czp-foot{ text-align:center; font-size:11.5px; color:var(--czp-muted,#5a687c); }
</style>
</head>
<body class="czp" style="--czp-surface: {{ $frame['surface'] }}; --czp-card: {{ $frame['card'] }}; --czp-line: {{ $frame['line'] }}; --czp-ink: {{ $frame['ink'] }}; --czp-heading: {{ $frame['heading'] }}; --czp-muted: {{ $frame['muted'] }}; --czp-primary: {{ $frame['primary'] }}; --czp-primary-soft: {{ $frame['primary_soft'] }}; --czp-primary-deep: {{ $frame['primary_deep'] }}; --czp-font: {{ $frame['font'] }};">
<div class="czp-shell">

    <div class="czp-brand">
        @if($frame['logo'] !== '')
            <img src="{{ $frame['logo'] }}" alt="">
        @endif
        <div>
            <div class="czp-brand-name">{{ $frame['company'] }}</div>
            <div class="czp-brand-tag">Email preview — sample data, nothing was sent</div>
        </div>
    </div>

    <div class="czp-card" style="border-top:3px solid {{ $frame['primary'] }};">
        <dl class="czp-env">
            <div class="czp-row"><dt>Template</dt><dd>{{ $doc['name'] }} · {{ $doc['type_label'] }}</dd></div>
            <div class="czp-row"><dt>To</dt><dd>Alex Sample &lt;alex@example.test&gt;</dd></div>
            <div class="czp-row"><dt>Subject</dt><dd class="czp-subject">{{ $doc['subject'] }}</dd></div>
        </dl>
        <div class="czp-pills">
            @if($doc['custom'])
                <span class="czp-pill czp-pill--custom">custom body in use</span>
            @else
                <span class="czp-pill">built-in design in use</span>
            @endif
            @if($doc['plaintext'])<span class="czp-pill">plain text only</span>@endif
            @if($doc['disabled'])<span class="czp-pill czp-pill--warn">switched off</span>@endif
        </div>
        @if(! $doc['custom'])
            <p class="czp-note">The <strong>built-in design</strong> is what recipients get. The wording below is the stored reference copy — it only replaces the design once the body is changed and saved.</p>
        @endif
        @if($doc['custom'] && $doc['plaintext'])
            <p class="czp-note">This template sends <strong>plain text only</strong> — the HTML frame is cleared and the text below is the message.</p>
        @endif
        @if($doc['disabled'])
            <p class="czp-note czp-note--warn">This template is <strong>switched off</strong>: its mail is not sent. PNLCS never suppresses a handful of emails a customer cannot recover without — password resets, verification, confirmation codes and withdrawal receipts.</p>
        @endif
        @if($doc['unresolved'] !== [])
            <p class="czp-note czp-note--warn">No sample data exists for <strong>{{ implode(', ', $doc['unresolved']) }}</strong>. In a real send, a subject or body still holding an empty merge field is left exactly as the mailable built it.</p>
        @endif
    </div>

    <div class="czp-card czp-mail">
        @if($doc['custom'] && $doc['plaintext'])
            <pre>{{ $doc['body_text'] }}</pre>
        @else
            {!! $doc['body_html'] !!}
        @endif
    </div>

    <div class="czp-foot">Rendered by Cloudzy Studio with sample data through the same merge and rendering rules as the live pipeline. No email was sent.</div>
</div>
</body>
</html>
