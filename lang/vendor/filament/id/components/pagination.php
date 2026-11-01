<?php

$labels = require base_path('vendor/filament/support/resources/lang/id/components/pagination.php');
$labels['overview'] = '{0} 0 dari 0|{1} 1 dari 1|[2,*] :first–:last dari :total';
$labels['fields']['records_per_page']['label'] = 'Baris';
$labels['actions']['first']['label'] = 'Halaman pertama';
$labels['actions']['last']['label'] = 'Halaman terakhir';
$labels['actions']['previous']['label'] = 'Halaman sebelumnya';
$labels['actions']['next']['label'] = 'Halaman berikutnya';

return $labels;
