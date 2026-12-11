<?php

return [
    'title' => "Share my location isn't working",
    'permission_title' => 'How to allow location',
    'permission_intro' => 'Your browser blocked location access for this site. Allow location permission in your browser, then try again:',
    'footer_note' => "Still not working? Use 'Enter location manually' — it sends a static pin without GPS.",

    'permission_steps' => [
        [
            'label' => 'Chrome / Edge (Desktop)',
            'detail' => 'Click the lock or site-settings icon in the address bar -> Site settings -> Location -> Allow, then reload the page. You can also check chrome://settings/content/location and make sure "Sites can ask for your location" is On.',
        ],
        [
            'label' => 'Safari (macOS)',
            'detail' => 'Open Safari -> Settings for This Website (or Safari > Settings > Websites > Location) -> set this site to Allow, then reload.',
        ],
        [
            'label' => 'Chrome (Android)',
            'detail' => 'Tap the lock or site-info icon in the address bar -> Permissions -> Location -> Allow (with Precise location = On), then reload.',
        ],
        [
            'label' => 'Safari / Chrome (iOS)',
            'detail' => 'Open iOS Settings -> Privacy & Security -> Location Services = On -> Safari Websites / Chrome -> While Using the App + Precise Location = On, then reload.',
        ],
    ],

    'oses' => [
        'windows' => [
            'label' => 'Windows',
            'icon' => 'bi-windows',
            'badge' => 'Most common fix',
            'summary' => 'On Windows laptops, location timeouts (error code 3) usually happen when the Windows Geolocation Service is stopped or Wi-Fi scanning is off.',
            'steps' => [
                [
                    'title' => 'Settings > Privacy & security > Location',
                    'items' => [
                        'Location services = On',
                        'Let apps access your location = On',
                        'Let desktop apps access your location = On',
                        'Google Chrome / Edge = On',
                    ],
                ],
                [
                    'title' => 'Start the Windows Geolocation Service',
                    'description' => 'Press Win+R -> type services.msc -> find "Geolocation Service" -> Startup type = Automatic -> click Start.',
                ],
                [
                    'title' => 'Turn the Wi-Fi adapter on even if using Ethernet',
                    'description' => 'Windows positions via Wi-Fi scan, so location lookup often fails when Wi-Fi is turned off.',
                ],
                [
                    'title' => 'Allow location in Chrome',
                    'description' => 'In Chrome: lock icon -> Site settings -> Location -> Allow; chrome://settings/content/location -> "Sites can ask for your location" = On.',
                ],
                [
                    'title' => 'Fully quit and reopen Chrome',
                    'description' => 'Fully quit Chrome (Task Manager -> end all Chrome processes) and reopen.',
                ],
                [
                    'title' => 'Disable VPN and verify with Google Maps',
                    'description' => 'Disable VPN while testing. Test Google Maps "my location" first.',
                ],
                [
                    'title' => 'Check for managed-device policy',
                    'description' => 'If the Location toggle is greyed out, it is a managed-device policy; admin is required.',
                ],
            ],
        ],

        'macos' => [
            'label' => 'macOS',
            'icon' => 'bi-apple',
            'badge' => null,
            'summary' => 'macOS uses CoreLocation and Wi-Fi scanning to determine your position.',
            'steps' => [
                [
                    'title' => 'System Settings > Privacy & Security > Location Services = On',
                    'description' => 'Ensure Location Services is turned on.',
                ],
                [
                    'title' => 'Enable the browser in the list',
                    'description' => 'Turn on location access for Google Chrome, Safari, or your current browser in the Location Services app list.',
                ],
                [
                    'title' => 'Wi-Fi = On (System Settings > Network)',
                    'description' => 'Keep Wi-Fi turned on so macOS can determine your position accurately.',
                ],
                [
                    'title' => 'Browser site permission = Allow; restart the browser if needed',
                    'description' => 'Allow location permission for this site in your browser address bar, then restart the browser if it still does not update.',
                ],
            ],
        ],

        'android' => [
            'label' => 'Android',
            'icon' => 'bi-android2',
            'badge' => null,
            'summary' => 'Android requires both device location accuracy and browser site permission.',
            'steps' => [
                [
                    'title' => 'Settings > Location = On',
                    'description' => 'Turn on device Location in Android Settings.',
                ],
                [
                    'title' => 'Google Location Accuracy = On',
                    'description' => 'Under Location > Location services, enable Google Location Accuracy (Improve Location Accuracy).',
                ],
                [
                    'title' => 'Chrome: site settings > Location = Allow; Precise location = On',
                    'description' => 'Check Chrome site permissions for this site and ensure Precise location is enabled.',
                ],
                [
                    'title' => 'Test outdoors',
                    'description' => 'If GPS signal is weak indoors, step near a window or test outdoors.',
                ],
            ],
        ],

        'ios' => [
            'label' => 'iOS',
            'icon' => 'bi-phone',
            'badge' => null,
            'summary' => 'iPhone and iPad require system Location Services and Precise Location for your browser.',
            'steps' => [
                [
                    'title' => 'Settings > Privacy & Security > Location Services = On',
                    'description' => 'Make sure Location Services is switched on.',
                ],
                [
                    'title' => 'Safari/Chrome > While Using the App + Precise Location = On',
                    'description' => 'In Location Services, select Safari Websites or Chrome, set Allow Location Access to While Using the App, and turn Precise Location = On.',
                ],
                [
                    'title' => 'Test outdoors',
                    'description' => 'Move near a window or test outdoors if GPS fix times out.',
                ],
            ],
        ],
    ],
];
