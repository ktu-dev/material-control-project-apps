<?php

return [
    'groups' => [
        'Utama' => [
            ['label' => 'Dashboard',        'route' => 'dashboard',       'match' => 'dashboard',     'icon' => 'home',      'bottom' => true],
            ['label' => 'Project',          'route' => 'projects.index',  'match' => 'projects.*',    'icon' => 'folder'],
        ],
        'Material' => [
            ['label' => 'MTO',              'route' => 'mto.index',       'match' => 'mto.*',         'icon' => 'doc'],
            ['label' => 'Material Request', 'route' => 'requests.index',  'match' => 'requests.*',    'icon' => 'clipboard', 'bottom' => true],
            ['label' => 'Summary',          'route' => 'summary.index',   'match' => 'summary.*',     'icon' => 'chart',     'bottom' => true],
            ['label' => 'Breakdown',        'route' => 'breakdown.index', 'match' => 'breakdown.*',   'icon' => 'table',     'bottom' => true],
        ],
        'Master Data' => [
            ['label' => 'Material',         'route' => 'materials.index', 'match' => 'materials.*',   'icon' => 'database'],
            ['label' => 'Panel',            'route' => 'panels.index',    'match' => 'panels.*',      'icon' => 'database'],
            ['label' => 'User',             'route' => 'users.index',     'match' => 'users.*',       'icon' => 'users'],
        ],
    ],
];
