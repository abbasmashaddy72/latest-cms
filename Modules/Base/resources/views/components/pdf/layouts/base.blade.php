<!DOCTYPE html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>{{ $title }}</title>
    <link rel="stylesheet" href="{{ public_path('css/pdf.css') }}" />
    <style>
        @page {
            margin: 0 !important;
            padding: 0 !important;
        }

        body {
            margin: 1cm 1cm;
        }

        body,
        body * {
            font-family: 'DejaVu Sans', sans-serif !important;
            letter-spacing: normal !important;
            word-spacing: normal !important;
        }

        .font-medium {
            font-weight: 400;
        }

        h1,
        h2,
        .font-semibold,
        .font-bold {
            font-weight: 700;
        }

        .pagenum:before {
            content: counter(page);
        }

        .page-break {
            page-break-after: always;
        }

        .page-break-before {
            page-break-before: always;
        }
    </style>
</head>

<body class="bg-white font-sans text-sm text-gray-700">
    <!-- Header -->
    <header class="fixed top-0 right-0 left-0 flex h-[1cm] items-center justify-center bg-blue-600 py-2 text-center text-sm font-semibold text-white">
        <h1><span class="font-bold">{{ config('app.name') }}</span> - {{ $title }}</h1>
    </header>

    <!-- Footer -->
    <footer class="fixed right-0 bottom-0 left-0 h-[1cm] bg-blue-600 px-4 py-2 text-xs font-light text-white">
        <div class="table w-full">
            <div class="table-row">
                <!-- Left-aligned content -->
                <div class="table-cell text-left">
                    {{ __('base::blade.base_powered_label', ['value' => config('custom.central_name')]) }} | {{ __('base::blade.base_generated_label', ['value' => date('l, F j, Y \a\t g:i A')]) }}
                </div>
                <!-- Right-aligned page number -->
                <div class="table-cell text-right">{{ __('base::blade.base_page_label') }} <span class="pagenum"></span></div>
            </div>
        </div>
    </footer>

    <!-- Main Content -->
    <main class="mt-[2.5cm] mb-[2.5cm]">{{ $slot }}</main>
</body>
</html>
