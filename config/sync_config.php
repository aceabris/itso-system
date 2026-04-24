<?php
return [
    'connections' => [
        'local' => [
            'host' => 'localhost',
            'port' => 3306,
            'username' => 'root',
            'password' => '',
            'database' => 'if0_39624059_lab_logbook',
            'charset' => 'utf8mb4'
        ],
        'online' => [
            'host' => '195.35.61.59',
            'port' => 3306,
            'username' => 'u440096293_usr_vvNARor2',
            'password' => 'pS?7jIO^',
            'database' => 'u440096293_db_vvNARor2',
            'charset' => 'utf8mb4'
        ]
    ],
    'options' => [
        'include_tables' => [],
        'exclude_tables' => [
            'sync_status',
            'lab1_schedule',
            'lab2_schedule',
            'lab3_schedule',
            'lab4_schedule',
            'lab5_schedule',
            'lab6_schedule',
            'lab7_schedule',
            'lab8_schedule',
            'lab9_schedule',
            'faculty_tb',
            'lab_borrowers',
            'report_logs',
            'itso_scans',
            'import_teacher_sched'

        ],
        'preferred_incremental_columns' => [
            'updated_at',
            'modified_at',
            'last_updated',
            'updated_on'
        ],
        'preferred_updated_at_columns' => [
            'updated_at',
            'modified_at',
            'last_updated',
            'updated_on'
        ],
        'sync_missing_columns' => true,
        'log_file' => __DIR__ . '/../logs/db_sync.log',
        'connect_timeout' => 10,
        'progress_emit_interval_rows' => 100
    ]
];
