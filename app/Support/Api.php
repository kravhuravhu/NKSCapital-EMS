<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Session;

class Api
{
    protected const API_PREFIX = '/api/v1';

    public static function token(): ?string
    {
        return Session::get('api_token');
    }

    public static function setToken(string $token): void
    {
        Session::put('api_token', $token);
    }

    public static function forgetToken(): void
    {
        Session::forget('api_token');
    }

    public static function get(string $path, array $query = []): array
    {
        return self::dispatch('GET', $path, $query);
    }

    public static function post(string $path, array $body = []): array
    {
        return self::dispatch('POST', $path, $body);
    }

    public static function put(string $path, array $body = []): array
    {
        return self::dispatch('PUT', $path, $body);
    }

    public static function patch(string $path, array $body = []): array
    {
        return self::dispatch('PATCH', $path, $body);
    }

    public static function delete(string $path, array $body = []): array
    {
        return self::dispatch('DELETE', $path, $body);
    }

    protected static function dispatch(string $method, string $path, array $payload): array
    {
        return self::handleSubRequest($method, $path, $payload);
    }

    public static function upload(string $path, array $body = [], array $files = []): array
    {
        return self::handleSubRequest('POST', $path, $body, $files);
    }

    protected static function handleSubRequest(string $method, string $path, array $payload, array $files = []): array
    {
        $outerRequest = app()->bound('request') ? app('request') : null;
        $router = app('router');
        $outerRoute = $router->current();

        $server = $outerRequest ? $outerRequest->server->all() : [];
        unset($server['CONTENT_LENGTH'], $server['CONTENT_TYPE'], $server['HTTP_X_LIVEWIRE']);

        $baseUrl = $outerRequest ? rtrim($outerRequest->getBaseUrl(), '/') : '';
        $uri = $baseUrl . self::API_PREFIX . '/' . ltrim($path, '/');

        $request = Request::create($uri, $method, $payload, [], $files, $server);
        $request->headers->set('Accept', 'application/json');
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');
        $request->headers->set('X-Internal-Request', '1');

        if ($token = self::token()) {
            $request->headers->set('Authorization', 'Bearer ' . $token);
        }

        if ($impersonatedBy = Session::get('impersonated_by_user_id')) {
            $request->headers->set('X-Impersonated-By', (string) $impersonatedBy);
        }

        if (! empty($files)) {
            $request->files->replace($files);
        }

        try {
            $response = app()->handle($request);
        } finally {
            if ($outerRequest) {
                app()->instance('request', $outerRequest);
                Facade::clearResolvedInstance('request');
            }

            if ($outerRoute && $outerRequest) {
                // Restore router's current request/route references if possible
                try {
                    $ref = new \ReflectionObject($router);
                    if ($ref->hasProperty('current')) {
                        $prop = $ref->getProperty('current');
                        $prop->setAccessible(true);
                        $prop->setValue($router, $outerRoute);
                    }
                    if ($ref->hasProperty('currentRequest')) {
                        $prop = $ref->getProperty('currentRequest');
                        $prop->setAccessible(true);
                        $prop->setValue($router, $outerRequest);
                    }
                } catch (\Throwable) {
                    // Safe fallback: outer request is already restored in container
                }
            }
        }

        $status = $response->getStatusCode();
        $json = json_decode($response->getContent(), true) ?? [];

        return [
            'ok' => $status >= 200 && $status < 300,
            'status' => $status,
            'data' => $json['data'] ?? null,
            'errors' => $json['errors'] ?? null,
            'message' => $json['message'] ?? null,
            'raw' => $json,
        ];
    }
}