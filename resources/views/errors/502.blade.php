@include('errors.page', ['page' => \App\Support\HttpStatus::for(502), 'exception' => $exception ?? null])
