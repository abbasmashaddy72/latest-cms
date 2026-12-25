<img
    src="{{ $url }}"
    alt="{{ config('app.name') }}"
    style="display: block; object-fit: contain; max-width: 100%; max-height: 8rem; width: {{ $sizing === 'height' ? 'auto' : $width . 'rem' }}; height: {{ $sizing === 'width' ? 'auto' : $height . 'rem' }};" />
