@include('errors.page', ['page' => \App\Support\HttpStatus::for(423), 'exception' => $exception ?? null])
