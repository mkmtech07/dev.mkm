@php($errorPage = app(\App\Services\CustomErrorPageService::class)->renderErrorPageData('419'))
@include('errors.layout', ['errorPage' => $errorPage])
