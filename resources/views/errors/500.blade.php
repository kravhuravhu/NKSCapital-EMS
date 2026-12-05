@include('errors.page', ['page' => \App\Support\HttpStatus::for(500), 'exception' => $exception ?? null])
