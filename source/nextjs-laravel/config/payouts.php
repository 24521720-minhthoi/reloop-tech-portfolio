<?php

return [
    'banks' => collect(json_decode(file_get_contents(resource_path('data/vietqr-banks.json')), true)['banks'])->keyBy('bin')->all(),
];
