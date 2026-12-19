<?php
declare(strict_types=1);

/** @var App\Core\Router $router */

use App\Controllers\AdminController;
use App\Controllers\AttachmentController;
use App\Controllers\AuthController;
use App\Controllers\ChangeController;
use App\Controllers\DailyController;
use App\Controllers\DashboardController;
use App\Controllers\NotificationController;
use App\Controllers\ReportController;
use App\Controllers\RoleController;
use App\Controllers\SprintController;
use App\Controllers\TaskController;
use App\Controllers\TicketController;
use App\Controllers\UserController;

// Authentication
$router->get('/login', [AuthController::class, 'loginForm'], true);
$router->post('/login', [AuthController::class, 'login'], true);
$router->post('/logout', [AuthController::class, 'logout']);
$router->get('/password', [AuthController::class, 'passwordForm']);
$router->post('/password', [AuthController::class, 'changePassword']);

// Dashboards
$router->get('/', [DashboardController::class, 'home']);
$router->get('/executive', [DashboardController::class, 'executive']);

// Notifications
$router->get('/notifications', [NotificationController::class, 'index']);
$router->get('/notifications/{id}', [NotificationController::class, 'open']);
$router->post('/notifications/read-all', [NotificationController::class, 'readAll']);

// Support tickets and service requests
$router->get('/tickets', [TicketController::class, 'index']);
$router->get('/tickets/new', [TicketController::class, 'create']);
$router->post('/tickets', [TicketController::class, 'store']);
$router->get('/tickets/{id}', [TicketController::class, 'show']);
$router->post('/tickets/{id}/comment', [TicketController::class, 'comment']);
$router->post('/tickets/{id}/assign', [TicketController::class, 'assign']);
$router->post('/tickets/{id}/take', [TicketController::class, 'take']);
$router->post('/tickets/{id}/status', [TicketController::class, 'status']);
$router->post('/tickets/{id}/triage', [TicketController::class, 'triage']);
$router->post('/tickets/{id}/resolve', [TicketController::class, 'resolve']);
$router->post('/tickets/{id}/close', [TicketController::class, 'close']);
$router->post('/tickets/{id}/reopen', [TicketController::class, 'reopen']);
$router->post('/tickets/{id}/cancel', [TicketController::class, 'cancel']);
$router->post('/tickets/{id}/attach', [TicketController::class, 'attach']);

// Change logsheet
$router->get('/changes', [ChangeController::class, 'index']);
$router->get('/changes/new', [ChangeController::class, 'create']);
$router->post('/changes', [ChangeController::class, 'store']);
$router->get('/changes/{id}', [ChangeController::class, 'show']);
$router->get('/changes/{id}/edit', [ChangeController::class, 'edit']);
$router->post('/changes/{id}', [ChangeController::class, 'update']);
$router->post('/changes/{id}/submit', [ChangeController::class, 'submit']);
$router->post('/changes/{id}/decide', [ChangeController::class, 'decide']);
$router->post('/changes/{id}/complete', [ChangeController::class, 'complete']);
$router->post('/changes/{id}/review', [ChangeController::class, 'review']);
$router->post('/changes/{id}/cancel', [ChangeController::class, 'cancel']);
$router->post('/changes/{id}/comment', [ChangeController::class, 'comment']);
$router->post('/changes/{id}/attach', [ChangeController::class, 'attach']);

// Daily plans and reports
$router->get('/daily', [DailyController::class, 'myDay']);
$router->post('/daily', [DailyController::class, 'save']);
$router->get('/daily/team', [DailyController::class, 'team']);
$router->get('/daily/{id}', [DailyController::class, 'show']);
$router->post('/daily/{id}/review', [DailyController::class, 'review']);

// Sprints & Kanban board
$router->get('/board', [SprintController::class, 'board']);
$router->post('/board/quick-task', [SprintController::class, 'quickCreate']);
$router->get('/sprints', [SprintController::class, 'index']);
$router->post('/sprints', [SprintController::class, 'store']);
$router->post('/sprints/{id}/start', [SprintController::class, 'start']);
$router->post('/sprints/{id}/complete', [SprintController::class, 'complete']);
$router->post('/sprints/assign-task/{id}', [SprintController::class, 'assignTask']);

// Tasks
$router->get('/tasks', [TaskController::class, 'index']);
$router->get('/tasks/new', [TaskController::class, 'create']);
$router->post('/tasks', [TaskController::class, 'store']);
$router->get('/tasks/{id}', [TaskController::class, 'show']);
$router->get('/tasks/{id}/drawer', [SprintController::class, 'detail']);
$router->get('/tasks/{id}/edit', [TaskController::class, 'edit']);
$router->post('/tasks/{id}', [TaskController::class, 'update']);
$router->post('/tasks/{id}/status', [TaskController::class, 'status']);
$router->post('/tasks/{id}/move', [SprintController::class, 'move']);
$router->post('/tasks/{id}/comment', [TaskController::class, 'comment']);
$router->post('/tasks/{id}/quick-comment', [SprintController::class, 'quickComment']);

// Attachments
$router->get('/attachments/{id}', [AttachmentController::class, 'download']);

// Reports
$router->get('/reports', [ReportController::class, 'index']);
$router->get('/reports/{code}', [ReportController::class, 'show']);

// Administration
$router->get('/admin/users', [UserController::class, 'index']);
$router->get('/admin/users/new', [UserController::class, 'create']);
$router->post('/admin/users', [UserController::class, 'store']);
$router->get('/admin/users/{id}', [UserController::class, 'edit']);
$router->post('/admin/users/{id}', [UserController::class, 'update']);
$router->post('/admin/users/{id}/reset-password', [UserController::class, 'resetPassword']);
$router->post('/admin/users/{id}/unlock', [UserController::class, 'unlock']);

$router->get('/admin/roles', [RoleController::class, 'index']);
$router->post('/admin/roles', [RoleController::class, 'store']);
$router->get('/admin/roles/{id}', [RoleController::class, 'edit']);
$router->post('/admin/roles/{id}', [RoleController::class, 'update']);

$router->get('/admin/report-access', [AdminController::class, 'reportAccess']);
$router->post('/admin/report-access/roles', [AdminController::class, 'saveRoleReports']);
$router->post('/admin/report-access/users', [AdminController::class, 'grantUserReport']);
$router->post('/admin/report-access/users/{id}/revoke', [AdminController::class, 'revokeUserReport']);

$router->get('/admin/lookups', [AdminController::class, 'lookups']);
$router->post('/admin/lookups', [AdminController::class, 'saveLookup']);
$router->get('/admin/audit', [AdminController::class, 'audit']);
