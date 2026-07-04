@php($errorPage = app(\App\Services\CustomErrorPageService::class)->renderErrorPageData('500'))
@include('errors.layout', ['errorPage' => $errorPage])
