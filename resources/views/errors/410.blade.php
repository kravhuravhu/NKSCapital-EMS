@include('errors.page', ['page' => \App\Support\HttpStatus::for(410), 'exception' => $exception ?? null])
