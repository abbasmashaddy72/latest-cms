<?php

declare(strict_types=1);

$apiContractConfiguration = ['adapters' => []];
$apiContractConfiguration['adapters'][] = ['adapter' => 'Modules\\API\\Adapters\\ConfiguredReadAdapter', 'options' => ['resource' => 'Modules\\CMS\\Filament\\Resources\\CategoryResource', 'panel' => 'cms', 'module' => 'cms', 'slug' => 'categorys', 'fields' => ['id' => ['type' => ['integer', 'string', 'null']], 'title' => ['type' => ['string', 'null']], 'slug' => ['type' => ['string', 'null']], 'status' => ['type' => ['string', 'null']]], 'search' => ['title'], 'sorts' => ['id', 'title'], 'filters' => ['status']]];
$apiContractConfiguration['adapters'][] = ['adapter' => 'Modules\\API\\Adapters\\ConfiguredReadAdapter', 'options' => ['resource' => 'Modules\\CMS\\Filament\\Resources\\PageResource', 'panel' => 'cms', 'module' => 'cms', 'slug' => 'pages', 'fields' => ['id' => ['type' => ['integer', 'string', 'null']], 'title' => ['type' => ['string', 'null']], 'slug' => ['type' => ['string', 'null']], 'status' => ['type' => ['string', 'null']]], 'search' => ['title'], 'sorts' => ['id', 'title'], 'filters' => ['status']]];
$apiContractConfiguration['adapters'][] = ['adapter' => 'Modules\\API\\Adapters\\ConfiguredReadAdapter', 'options' => ['resource' => 'Modules\\CMS\\Filament\\Resources\\PostResource', 'panel' => 'cms', 'module' => 'cms', 'slug' => 'posts', 'fields' => ['id' => ['type' => ['integer', 'string', 'null']], 'title' => ['type' => ['string', 'null']], 'slug' => ['type' => ['string', 'null']], 'status' => ['type' => ['string', 'null']]], 'search' => ['title'], 'sorts' => ['id', 'title'], 'filters' => ['status']]];

return $apiContractConfiguration;
