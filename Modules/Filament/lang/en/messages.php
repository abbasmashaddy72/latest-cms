<?php

declare(strict_types=1);

return [
    'country_json_help' => 'Enter a JSON array or object. Existing values are displayed as formatted JSON.',
    'rules' => [
        'media_upload' => [
            'max_size_validation' => 'The file must not be larger than :size MiB.',
        ],
    ],
    'select_hint' => 'Maximum file size: :size MiB',
    'settings' => [
        'secret_hint' => 'Leave blank to keep the stored secret.',
    ],
    'settings_saved' => ':section saved',
    'upload' => [
        'max_files' => '{1} Upload up to :count file.|[2,*] Upload up to :count files.',
        'scan_required' => 'Files must pass the security and malware checks.',
        'size_only' => 'Maximum :size MiB per file.',
        'types' => [
            'binary' => 'Binary files',
            'bmp' => 'BMP',
            'doc' => 'DOC',
            'docx' => 'DOCX',
            'dotx' => 'DOTX',
            'gif' => 'GIF',
            'ico' => 'ICO',
            'images' => 'Images',
            'jpeg' => 'JPG/JPEG',
            'pdf' => 'PDF',
            'png' => 'PNG',
            'rar' => 'RAR',
            'svg' => 'SVG',
            'tar' => 'TAR',
            'txt' => 'TXT',
            'webp' => 'WebP',
            'xls' => 'XLS',
            'xlsm' => 'XLSM',
            'xlsx' => 'XLSX',
            'xltm' => 'XLTM',
            'xltx' => 'XLTX',
            'zip' => 'ZIP',
        ],
        'types_and_size' => 'Accepted: :types. Maximum :size MiB per file.',
    ],
];
