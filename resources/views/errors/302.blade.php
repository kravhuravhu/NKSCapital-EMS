@include('errors.page', ['page' => \App\Support\HttpStatus::for(302), 'exception' => $exception ?? null])
