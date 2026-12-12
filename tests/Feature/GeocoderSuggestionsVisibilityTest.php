<?php

it('does not clip the geocoder suggestion list', function () {
    $views = [
        'views/events/create.blade.php',
        'views/events/edit.blade.php',
        'views/profile/preferences.blade.php',
    ];

    foreach ($views as $view) {
        $contents = file_get_contents(resource_path($view));

        expect($contents)
            ->toContain('id="geocoder-container"')
            ->not->toContain('geocoder-container" class="mb-3 rounded-xl overflow-hidden');
    }
});
