<?php

declare(strict_types=1);

$extensions = array_values(array_filter(array_map(
    static fn (string $item): string => strtolower(trim($item)),
    explode(',', (string) env(
        'UPLOAD_ALLOWED_EXTENSIONS',
        'pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png,tif,tiff,webp,txt,csv,svg,dxf,dwg,geojson,kml,kmz,stl,obj,gltf,glb,ifc,shp'
    ))
)));

return [
    'max_size_mb' => (int) env('UPLOAD_MAX_SIZE_MB', 20),
    'allowed_extensions' => $extensions,
    'allowed_mimes' => [
        'pdf' => ['application/pdf'],
        'doc' => ['application/msword'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'xls' => ['application/vnd.ms-excel'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        'ppt' => ['application/vnd.ms-powerpoint'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'tif' => ['image/tiff'],
        'tiff' => ['image/tiff'],
        'webp' => ['image/webp'],
        'txt' => ['text/plain'],
        'csv' => ['text/plain', 'text/csv', 'application/csv'],
        'svg' => ['image/svg+xml', 'text/plain', 'application/xml', 'text/xml'],
        'dxf' => ['application/dxf', 'image/vnd.dxf', 'application/octet-stream', 'text/plain'],
        'dwg' => ['application/acad', 'application/octet-stream', 'image/vnd.dwg'],
        'geojson' => ['application/geo+json', 'application/json', 'text/plain'],
        'kml' => ['application/vnd.google-earth.kml+xml', 'application/xml', 'text/xml', 'text/plain'],
        'kmz' => ['application/vnd.google-earth.kmz', 'application/zip', 'application/octet-stream'],
        'stl' => ['model/stl', 'application/sla', 'application/octet-stream', 'text/plain'],
        'obj' => ['model/obj', 'text/plain', 'application/octet-stream'],
        'gltf' => ['model/gltf+json', 'application/json', 'text/plain'],
        'glb' => ['model/gltf-binary', 'application/octet-stream'],
        'ifc' => ['application/x-step', 'application/octet-stream', 'text/plain'],
        'shp' => ['application/octet-stream', 'application/x-qgis'],
    ],
    'blocked_extensions' => ['php', 'phtml', 'phar', 'exe', 'js', 'html', 'htm', 'shtml', 'cgi', 'pl', 'asp', 'aspx'],
];
