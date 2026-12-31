(function () {
    'use strict';

    var viewer = document.getElementById('tech-viewer');
    if (!viewer) {
        return;
    }

    var ext = viewer.getAttribute('data-ext');
    var src = viewer.getAttribute('data-src');
    var map = document.getElementById('gis-map');

    if (map && ext === 'svg') {
        map.innerHTML = '<img src="' + src + '" alt="Pratinjau SVG" style="max-width:100%">';
        return;
    }

    if (map && (ext === 'geojson' || ext === 'kml' || ext === 'dxf')) {
        map.innerHTML = '<iframe class="text-preview" src="' + src + '" title="Pratinjau teknis"></iframe>';
    }
})();
