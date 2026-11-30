@php
    $home = auth()->check()
        ? route(\App\Support\RouteRole::dashboardRouteForUser(auth()->user()))
        : route('login');
@endphp
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Access denied | NKS Capital</title>
        <style>
            body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #F6F4EE; font-family: system-ui, sans-serif; color: #2b2b2b; }
            .card { max-width: 420px; padding: 36px; background: #fff; border-radius: 12px; border: 1px solid #e8e2d2; text-align: center; }
            h1 { margin: 0 0 8px; font-size: 20px; }
            p { margin: 0 0 20px; color: #6b6b6b; font-size: 14px; line-height: 1.5; }
            a { display: inline-block; padding: 10px 18px; background: #C8983B; color: #fff; border-radius: 8px; text-decoration: none; font-size: 14px; font-weight: 600; }
        </style>
    </head>
    <body>
        <div class="card">
            <h1>You do not have access to this page</h1>
            <p>{{ $exception->getMessage() ?: 'Your role does not include this area.' }} If you think this is a mistake, ask an administrator to review your role.</p>
            <a href="{{ $home }}">Back to my dashboard</a>
        </div>
    </body>
</html>