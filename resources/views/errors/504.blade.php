@include('errors.page', ['page' => \App\Support\HttpStatus::for(504), 'exception' => $exception ?? null])
