<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Storage Directory
    |--------------------------------------------------------------------------
    |
    | Root directory of the Media Library on the media disk (config
    | "cms.media_disk"). Uploads are stored under "{directory}/{year}/{month}"
    | and every customised file URL stays inside this directory.
    |
    */

    'directory' => 'media',

    /*
    |--------------------------------------------------------------------------
    | Allowed File Types
    |--------------------------------------------------------------------------
    |
    | The keys match App\Enums\MediaType. Each type lists the extensions it
    | accepts with the MIME types the file's real content may be detected as,
    | and its maximum upload size in kilobytes. A file is accepted only when
    | its extension is listed AND its content matches that extension.
    |
    | SVG is deliberately absent: it can carry scripts that would run on the
    | site's own origin when opened from a public URL.
    |
    */

    'types' => [

        'image' => [
            'max_kilobytes' => (int) env('MEDIA_MAX_IMAGE_KB', 10 * 1024),
            'extensions' => [
                'jpg' => ['image/jpeg'],
                'jpeg' => ['image/jpeg'],
                'png' => ['image/png'],
                'webp' => ['image/webp'],
                'gif' => ['image/gif'],
            ],
        ],

        'video' => [
            'max_kilobytes' => (int) env('MEDIA_MAX_VIDEO_KB', 100 * 1024),
            'extensions' => [
                'mp4' => ['video/mp4'],
                'webm' => ['video/webm'],
                'mov' => ['video/quicktime'],
            ],
        ],

        'pdf' => [
            'max_kilobytes' => (int) env('MEDIA_MAX_DOCUMENT_KB', 20 * 1024),
            'extensions' => [
                'pdf' => ['application/pdf'],
            ],
        ],

        'document' => [
            'max_kilobytes' => (int) env('MEDIA_MAX_DOCUMENT_KB', 20 * 1024),
            'extensions' => [
                'doc' => ['application/msword', 'application/vnd.ms-office', 'application/x-ole-storage', 'application/CDFV2'],
                'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
            ],
        ],

        'spreadsheet' => [
            'max_kilobytes' => (int) env('MEDIA_MAX_DOCUMENT_KB', 20 * 1024),
            'extensions' => [
                'csv' => ['text/csv', 'text/plain', 'application/csv', 'text/x-csv'],
                'xls' => ['application/vnd.ms-excel', 'application/vnd.ms-office', 'application/x-ole-storage', 'application/CDFV2'],
                'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
            ],
        ],

        'presentation' => [
            'max_kilobytes' => (int) env('MEDIA_MAX_DOCUMENT_KB', 20 * 1024),
            'extensions' => [
                'ppt' => ['application/vnd.ms-powerpoint', 'application/vnd.ms-office', 'application/x-ole-storage', 'application/CDFV2'],
                'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
            ],
        ],

    ],

];
