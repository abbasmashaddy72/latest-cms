{{-- Legacy anonymous component used by global error pages even when Support is disabled. --}}
@if (view()->exists('support::components.whatsapp-support'))
    @include ('support::components.whatsapp-support')
@else
    <a href="https://wa.me/917702443016" target="_blank" rel="noopener noreferrer" class="text-green-600 hover:underline">{{ __('blade.support') }}</a>
@endif
