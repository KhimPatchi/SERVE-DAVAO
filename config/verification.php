<?php

return [
    'permit_verification_hosts' => array_values(array_filter(array_map(
        fn (string $host): string => strtolower(trim($host)),
        explode(',', (string) env('DAVAO_PERMIT_VERIFICATION_HOSTS', 'davaocity.gov.ph'))
    ))),

    'permit_max_kb' => (int) env('PERMIT_MAX_KB', 10240),
];
