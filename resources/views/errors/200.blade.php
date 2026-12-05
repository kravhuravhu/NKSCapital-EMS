@include('errors.page', ['page' => \App\Support\HttpStatus::for(200), 'exception' => $exception ?? null])
