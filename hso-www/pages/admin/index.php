<?php
require dirname(__DIR__).'/app/admin_init.php';
require dirname(__DIR__).'/app/admin_dashboard.php';
$report=dashboard_database();$s=settings();$commands=$report['commands'];
$needsReview=$commands===null?null:$commands['pending']+$commands['unknown'];
$history=$report['history'];$historyTotal=$history===null?null:array_sum(array_column($history,'total'));
$chartMax=$history===null?1:max(1,...array_column($history,'total'));
$pageTitle='Tổng quan vận hành';$pageDescription='Theo dõi máy chủ, hạng mục vận hành và những việc cần xử lý.';$adminPage='index.php';
$pageStyles=['public/admin-dashboard.css?v=2'];$pageScripts=['public/admin-dashboard.js?v=1'];
require dirname(__DIR__).'/app/admin_header.php';
require dirname(__DIR__).'/app/admin_dashboard_view.php';
require dirname(__DIR__).'/app/admin_footer.php';
