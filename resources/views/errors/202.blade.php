@include('errors.page', ['page' => \App\Support\HttpStatus::for(202), 'exception' => $exception ?? null])
