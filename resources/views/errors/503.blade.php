@php($errorPage = app(\App\Services\CustomErrorPageService::class)->renderErrorPageData('503'))
@include('errors.layout', ['errorPage' => $errorPage])
