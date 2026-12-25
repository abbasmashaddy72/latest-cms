<svg
    class="glass-surface__filter"
    xmlns="http://www.w3.org/2000/svg"
    style="position: fixed; width: 0; height: 0; overflow: hidden; pointer-events: none; z-index: -100"
    aria-hidden="true">
    <defs>
        <!-- Liquid Chromatic Aberration Lens Filter -->
        <filter id="glass-filter-_r_b_" color-interpolation-filters="sRGB" x="0%" y="0%" width="100%" height="100%">
            <feTurbulence type="fractalNoise" baseFrequency="0.008 0.012" numOctaves="2" seed="7" result="map" />
            <feDisplacementMap in="SourceGraphic" in2="map" id="redchannel" result="dispRed" scale="-20" xChannelSelector="R" yChannelSelector="G"></feDisplacementMap>
            <feColorMatrix in="dispRed" type="matrix" values="1 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 0 1 0" result="red"></feColorMatrix>
            <feDisplacementMap in="SourceGraphic" in2="map" id="greenchannel" result="dispGreen" scale="-24" xChannelSelector="R" yChannelSelector="G"></feDisplacementMap>
            <feColorMatrix in="dispGreen" type="matrix" values="0 0 0 0 0 0 1 0 0 0 0 0 0 0 0 0 0 0 1 0" result="green"></feColorMatrix>
            <feDisplacementMap in="SourceGraphic" in2="map" id="bluechannel" result="dispBlue" scale="-28" xChannelSelector="R" yChannelSelector="G"></feDisplacementMap>
            <feColorMatrix in="dispBlue" type="matrix" values="0 0 0 0 0 0 0 0 0 0 0 0 1 0 0 0 0 0 1 0" result="blue"></feColorMatrix>
            <feBlend in="red" in2="green" mode="screen" result="rg"></feBlend>
            <feBlend in="rg" in2="blue" mode="screen" result="output"></feBlend>
            <feGaussianBlur in="output" stdDeviation="3"></feGaussianBlur>
        </filter>

        <!-- Liquid Goo Merging Filter (Jhey Tompkins physics) -->
        <filter id="goo">
            <feGaussianBlur id="SvgjsFeGaussianBlur1000" result="SvgjsFeGaussianBlur1000" in="SourceGraphic" stdDeviation="13"></feGaussianBlur>
            <feColorMatrix
                id="SvgjsFeColorMatrix1001"
                result="SvgjsFeColorMatrix1001"
                in="SvgjsFeGaussianBlur1000"
                values="
          1 0 0 0 0
          0 1 0 0 0
          0 0 1 0 0
          0 0 0 13 -10
      "
                type="matrix"></feColorMatrix>
            <feComposite id="SvgjsFeComposite1002" result="SvgjsFeComposite1002" in="SvgjsFeColorMatrix1001" operator="atop"></feComposite>
        </filter>
    </defs>
</svg>
