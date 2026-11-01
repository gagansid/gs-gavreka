<?php

$labels = require base_path('vendor/filament/support/resources/lang/en/components/pagination.php');
$labels['overview'] = '{0} 0 of 0|{1} 1 of 1|[2,*] :first–:last of :total';
$labels['fields']['records_per_page']['label'] = 'Rows';
$labels['actions']['first']['label'] = 'First page';
$labels['actions']['last']['label'] = 'Last page';
$labels['actions']['previous']['label'] = 'Previous page';
$labels['actions']['next']['label'] = 'Next page';

return $labels;
