<?php

namespace App\Support;

use Illuminate\Http\Response;

/**
 * Single source of truth for every status page (2xx, 3xx, 4xx, 5xx).
 * group: success | redirect | client | server.
 * actions: home | back | login | reload | continue.
 */
class HttpStatus
{
    public const PAGES = [
        200 => ['group' => 'success', 'title' => 'All done', 'message' => 'Your request was completed successfully.', 'hint' => 'You can safely close this page or carry on working.', 'actions' => ['home']],
        201 => ['group' => 'success', 'title' => 'Created', 'message' => 'The record was created successfully.', 'hint' => 'It is now available in the portal.', 'actions' => ['home', 'back']],
        202 => ['group' => 'success', 'title' => 'Request received', 'message' => 'Your request has been accepted and is being processed in the background.', 'hint' => 'This can take a minute. You will get a notification and an email when it finishes.', 'actions' => ['home']],
        204 => ['group' => 'success', 'title' => 'Nothing to show', 'message' => 'The action worked, but there is no content to display.', 'hint' => '', 'actions' => ['home', 'back']],
        301 => ['group' => 'redirect', 'title' => 'This page has moved', 'message' => 'The page you opened has permanently moved to a new address.', 'hint' => 'Update your bookmark so you land on the right page next time.', 'actions' => ['continue', 'home']],
        302 => ['group' => 'redirect', 'title' => 'Taking you there', 'message' => 'You are being redirected to the page you need.', 'hint' => 'If nothing happens in a few seconds, use the button below.', 'actions' => ['continue', 'home']],
        304 => ['group' => 'redirect', 'title' => 'Already up to date', 'message' => 'The page has not changed since you last opened it.', 'hint' => 'Your browser is showing the latest saved copy.', 'actions' => ['reload', 'home']],
        307 => ['group' => 'redirect', 'title' => 'Temporary redirect', 'message' => 'This page is temporarily available at another address.', 'hint' => 'Your request was not lost. It will be repeated at the new address.', 'actions' => ['continue', 'home']],
        308 => ['group' => 'redirect', 'title' => 'This page has moved', 'message' => 'The page you opened now lives permanently at another address.', 'hint' => 'Your request will be repeated there automatically.', 'actions' => ['continue', 'home']],
        400 => ['group' => 'client', 'title' => 'Bad request', 'message' => 'We could not understand that request.', 'hint' => 'Go back, check what you entered, and try again.', 'actions' => ['back', 'home']],
        401 => ['group' => 'client', 'title' => 'Please sign in', 'message' => 'You need to sign in to see this page.', 'hint' => 'Your session may have ended. Sign in again to continue.', 'actions' => ['login']],
        402 => ['group' => 'client', 'title' => 'Payment required', 'message' => 'This feature needs an active subscription or licence.', 'hint' => 'Contact your administrator to have it enabled.', 'actions' => ['home', 'back']],
        403 => ['group' => 'client', 'title' => 'You do not have access', 'message' => 'Your role does not include this area.', 'hint' => 'If you think this is a mistake, ask an administrator to review your role.', 'actions' => ['home', 'back']],
        404 => ['group' => 'client', 'title' => 'Page not found', 'message' => 'The page you are looking for does not exist or has been moved.', 'hint' => 'Check the address, or head back to your dashboard.', 'actions' => ['home', 'back']],
        405 => ['group' => 'client', 'title' => 'Action not allowed', 'message' => 'This page does not accept that kind of request.', 'hint' => 'Go back and use the buttons on the page instead.', 'actions' => ['back', 'home']],
        408 => ['group' => 'client', 'title' => 'Request timed out', 'message' => 'Your connection took too long to send the request.', 'hint' => 'Check your internet connection and try again.', 'actions' => ['reload', 'home']],
        409 => ['group' => 'client', 'title' => 'Conflict', 'message' => 'This record was changed by someone else while you were working on it.', 'hint' => 'Reload the page to see the latest version, then repeat your change.', 'actions' => ['reload', 'back']],
        410 => ['group' => 'client', 'title' => 'No longer available', 'message' => 'This page or record has been permanently removed.', 'hint' => 'It will not come back. Head to your dashboard to continue.', 'actions' => ['home', 'back']],
        413 => ['group' => 'client', 'title' => 'File too large', 'message' => 'The file you tried to upload is bigger than we allow.', 'hint' => 'Compress it or choose a smaller file, then upload again.', 'actions' => ['back', 'home']],
        414 => ['group' => 'client', 'title' => 'Address too long', 'message' => 'The web address you opened is too long to process.', 'hint' => 'Go back and start from the page menu instead.', 'actions' => ['home', 'back']],
        415 => ['group' => 'client', 'title' => 'Unsupported file type', 'message' => 'We cannot accept that type of file.', 'hint' => 'Use a supported format such as PDF, PNG, JPG, DOCX or XLSX.', 'actions' => ['back', 'home']],
        419 => ['group' => 'client', 'title' => 'Page expired', 'message' => 'Your session timed out before the form was sent.', 'hint' => 'Reload the page and submit again. Your changes were not saved.', 'actions' => ['reload', 'home']],
        422 => ['group' => 'client', 'title' => 'Check your details', 'message' => 'Some of the information you submitted could not be processed.', 'hint' => 'Go back and correct the highlighted fields.', 'actions' => ['back', 'home']],
        423 => ['group' => 'client', 'title' => 'Locked', 'message' => 'This record is locked and cannot be changed right now.', 'hint' => 'It may be approved, archived or being edited by someone else.', 'actions' => ['back', 'home']],
        429 => ['group' => 'client', 'title' => 'Too many requests', 'message' => 'You have made too many requests in a short time.', 'hint' => 'Wait a minute, then try again.', 'actions' => ['reload', 'home']],
        500 => ['group' => 'server', 'title' => 'Something went wrong', 'message' => 'An unexpected error stopped us from finishing your request.', 'hint' => 'It is not your fault. Try again shortly, and contact support if it keeps happening.', 'actions' => ['reload', 'home']],
        501 => ['group' => 'server', 'title' => 'Not available yet', 'message' => 'This feature has not been set up on the server.', 'hint' => 'Contact your administrator.', 'actions' => ['home', 'back']],
        502 => ['group' => 'server', 'title' => 'Bad gateway', 'message' => 'A service we depend on sent back an invalid response.', 'hint' => 'Wait a moment and try again.', 'actions' => ['reload', 'home']],
        503 => ['group' => 'server', 'title' => 'Back in a moment', 'message' => 'The system is down for maintenance or is too busy to respond.', 'hint' => 'Your data is safe. Please try again in a few minutes.', 'actions' => ['reload']],
        504 => ['group' => 'server', 'title' => 'Gateway timeout', 'message' => 'A service we depend on took too long to answer.', 'hint' => 'Wait a moment and try again.', 'actions' => ['reload', 'home']],
    ];

    /** Details for a code, falling back to the generic page for its range. */
    public static function for(int $code): array
    {
        if (isset(self::PAGES[$code])) {
            return ['code' => $code] + self::PAGES[$code];
        }

        $fallback = match (true) {
            $code >= 500 => 500,
            $code >= 400 => 400,
            $code >= 300 => 302,
            default => 200,
        };

        return ['code' => $code] + self::PAGES[$fallback];
    }

    /** Render any status page, including the 2xx/3xx ones that the exception handler never shows. */
    public static function response(int $code, array $overrides = []): Response
    {
        $page = array_merge(self::for($code), $overrides, ['code' => $code]);

        // 2xx/3xx pages are shown with HTTP 200 (a 204/304 must not carry a body)
        return response()->view('errors.page', ['page' => $page], $code >= 400 ? $code : 200);
    }
}
