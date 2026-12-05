@include('errors.page', ['page' => \App\Support\HttpStatus::for(501), 'exception' => $exception ?? null])
