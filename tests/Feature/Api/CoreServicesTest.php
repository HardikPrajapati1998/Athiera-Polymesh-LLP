<?php

namespace Tests\Feature\Api;

use App\Models\Document;
use App\Models\ErpSetting;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CoreServicesTest extends TestCase
{
    use RefreshDatabase;

    public function test_encrypted_settings_are_masked_in_api_and_audited(): void
    {
        $user = User::factory()->create();
        $permission = Permission::factory()->create(['code' => 'core.settings.manage']);
        $user->permissions()->attach($permission, ['is_granted' => true]);

        $this->actingAs($user, 'sanctum')->postJson('/api/v1/settings', [
            'key' => 'mail.smtp_password',
            'value' => 'private-value',
            'value_type' => 'string',
            'is_encrypted' => true,
            'is_public' => false,
        ])->assertCreated()->assertJsonPath('data.value', null);

        $setting = ErpSetting::query()->where('key', 'mail.smtp_password')->firstOrFail();
        $this->assertNotSame('private-value', $setting->value);
        $this->assertSame('private-value', Crypt::decryptString($setting->value));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'core.setting.updated',
            'subject_id' => $setting->id,
        ]);
        $this->assertStringNotContainsString('private-value', json_encode($setting->fresh()->toArray()));
    }

    public function test_settings_endpoints_require_the_matching_permissions(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/settings')
            ->assertForbidden();

        $permission = Permission::factory()->create(['code' => 'core.settings.view']);
        $user->permissions()->attach($permission, ['is_granted' => true]);

        $this->actingAs($user->fresh(), 'sanctum')
            ->getJson('/api/v1/settings')
            ->assertOk();
    }

    public function test_documents_are_private_and_only_the_owner_can_view_or_download_them(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $permission = Permission::factory()->create(['code' => 'core.documents.create']);
        $owner->permissions()->attach($permission, ['is_granted' => true]);

        $response = $this->actingAs($owner, 'sanctum')->postJson('/api/v1/documents', [
            'file' => UploadedFile::fake()->create('policy.pdf', 4, 'application/pdf'),
        ])->assertCreated();

        $documentId = $response->json('data.id');
        $document = Document::query()->findOrFail($documentId);
        Storage::disk('local')->assertExists($document->path);

        $this->actingAs($otherUser, 'sanctum')->getJson("/api/v1/documents/{$documentId}")->assertForbidden();
        $this->actingAs($otherUser, 'sanctum')->get("/api/v1/documents/{$documentId}/download")->assertForbidden();
        $this->actingAs($owner, 'sanctum')->get("/api/v1/documents/{$documentId}/download")->assertOk();
    }

    public function test_users_can_only_read_and_mark_their_own_notifications(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $notification = DatabaseNotification::query()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\ExampleNotification',
            'notifiable_type' => User::class,
            'notifiable_id' => $owner->id,
            'data' => ['message' => 'Private update'],
        ]);

        $this->actingAs($otherUser, 'sanctum')
            ->patchJson("/api/v1/notifications/{$notification->id}/read")
            ->assertNotFound();
        $this->assertNull($notification->fresh()->read_at);

        $this->actingAs($owner, 'sanctum')
            ->patchJson("/api/v1/notifications/{$notification->id}/read")
            ->assertOk();
        $this->assertNotNull($notification->fresh()->read_at);
    }
}
