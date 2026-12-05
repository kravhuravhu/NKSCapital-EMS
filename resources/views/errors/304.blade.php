@include('errors.page', ['page' => \App\Support\HttpStatus::for(304), 'exception' => $exception ?? null])
