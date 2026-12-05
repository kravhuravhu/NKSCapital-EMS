@include('errors.page', ['page' => \App\Support\HttpStatus::for(301), 'exception' => $exception ?? null])
