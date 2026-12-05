@include('errors.page', ['page' => \App\Support\HttpStatus::for(400), 'exception' => $exception ?? null])
