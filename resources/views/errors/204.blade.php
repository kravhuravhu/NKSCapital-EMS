@include('errors.page', ['page' => \App\Support\HttpStatus::for(204), 'exception' => $exception ?? null])
