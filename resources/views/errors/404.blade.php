@php($errorPage = app(\App\Services\CustomErrorPageService::class)->renderErrorPageData('404'))
@include('errors.layout', ['errorPage' => $errorPage])
