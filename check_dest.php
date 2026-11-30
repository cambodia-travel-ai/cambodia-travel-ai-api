<?php

require 'vendor/autoload.php';

$app = require 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

$d = \App\Models\Destination::find(10);
echo $d ? $d->name_en . ' - Province: ' . $d->province_id : 'Not found';