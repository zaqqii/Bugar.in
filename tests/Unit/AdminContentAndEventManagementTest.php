<?php

namespace Tests\Unit;

use App\Http\Controllers\Admin\CommunityVerificationController;
use App\Http\Controllers\Admin\ContentController;
use App\Http\Controllers\Admin\EventController;
use App\Http\Controllers\Admin\ReportController;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AdminContentAndEventManagementTest extends TestCase
{
    public function test_admin_content_and_verification_controllers_expose_expected_actions(): void
    {
        foreach (['index', 'create', 'store', 'edit', 'update', 'destroy', 'togglePublish'] as $method) {
            $this->assertTrue(method_exists(ContentController::class, $method), "ContentController::{$method} harus ada.");
        }

        foreach (['index', 'approve', 'reject'] as $method) {
            $this->assertTrue(method_exists(CommunityVerificationController::class, $method), "CommunityVerificationController::{$method} harus ada.");
        }

        $this->assertTrue(method_exists(EventController::class, 'index'));
        $this->assertTrue(method_exists(EventController::class, 'show'));
    }

    public function test_admin_report_moderation_controller_exposes_all_enforcement_actions(): void
    {
        foreach ([
            'index',
            'show',
            'dismiss',
            'resolve',
            'warnCommunity',
            'updateStatus',
            'toggleCommunityStatus',
            'toggleUserStatus',
        ] as $method) {
            $this->assertTrue(method_exists(ReportController::class, $method), "Admin\\ReportController::{$method} harus ada.");
        }
    }

    public function test_admin_moderation_verification_and_content_routes_are_registered(): void
    {
        foreach ([
            'admin.reports.dismiss',
            'admin.reports.resolve',
            'admin.reports.community.warn',
            'admin.reports.update-status',
            'admin.reports.community.toggle-status',
            'admin.reports.user.toggle-status',
            'admin.verifications.approve',
            'admin.verifications.reject',
            'admin.communities.revoke-verification',
            'admin.contents.create',
            'admin.contents.store',
            'admin.contents.edit',
            'admin.contents.update',
            'admin.contents.destroy',
            'admin.contents.toggle-publish',
            'admin.audit-logs.recent-activity',
        ] as $routeName) {
            $this->assertTrue(Route::has($routeName), "Route {$routeName} harus terdaftar.");
        }
    }
}
