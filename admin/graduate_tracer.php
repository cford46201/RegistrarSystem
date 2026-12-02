<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
startSession();
requireRole('admin');
require __DIR__ . '/../includes/graduate_tracer_module.php';