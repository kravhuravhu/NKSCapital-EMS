@include('errors.page', ['page' => \App\Support\HttpStatus::for(405), 'exception' => $exception ?? null])
