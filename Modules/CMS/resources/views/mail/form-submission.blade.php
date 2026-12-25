<h1>{{ __('cms::labels.website.new_submission') }}</h1>
@foreach ($values as $label => $value)
    <p><strong>{{ $label }}</strong><br />{{ is_bool($value) ? ($value ? __('cms::labels.website.yes') : __('cms::labels.website.no')) : $value }}</p>
@endforeach
