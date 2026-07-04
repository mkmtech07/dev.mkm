@php($errorPage = app(\App\Services\CustomErrorPageService::class)->renderErrorPageData('403'))
@include('errors.layout', ['errorPage' => $errorPage])
