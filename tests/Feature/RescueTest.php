<?php

namespace Tests\Feature;

use App\Enums\RescueRole;
use App\Models\Rescue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RescueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_guests_must_log_in_to_submit(): void
    {
        $this->get(route('rescues.create'))->assertRedirect(route('login'));
    }

    public function test_user_submits_a_rescue_for_themselves_only(): void
    {
        $me = User::factory()->create();
        $friend = User::factory()->create();

        $this->actingAs($me)->post(route('rescues.store'), [
            'happened_on' => '2026-09-01',
            'location' => 'Lake Garda',
            'image' => UploadedFile::fake()->image('proof.jpg'),
            'role' => 'line_rescuer',
            'participants' => [['person' => $friend->isa_id, 'role' => 'victim']],
        ])->assertRedirect();

        $rescue = Rescue::sole();
        Storage::disk('public')->assertExists($rescue->image_path);
        $this->assertSame([[$me->id, 'line_rescuer']], $this->rolesIn($rescue));
    }

    #[DataProvider('rejectedRoles')]
    public function test_a_valid_role_is_required(?string $role): void
    {
        $this->actingAs(User::factory()->create())->post(route('rescues.store'), [
            'happened_on' => '2026-09-01',
            'location' => 'Lake Garda',
            'image' => UploadedFile::fake()->image('proof.jpg'),
            'role' => $role,
        ])->assertSessionHasErrors('role');

        $this->assertDatabaseCount('rescues', 0);
    }

    public static function rejectedRoles(): array
    {
        return ['missing' => [null], 'unknown' => ['hero']];
    }

    #[DataProvider('rejectedPhotos')]
    public function test_rejects_photos_that_are_too_large_or_not_an_allowed_type(string $name, int $kilobytes, string $message): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('rescues.store'), [
            'happened_on' => '2026-09-01',
            'location' => 'Lake Garda',
            'image' => UploadedFile::fake()->image($name)->size($kilobytes),
            'role' => 'victim',
        ])->assertSessionHasErrors(['image' => $message]);

        $this->assertDatabaseCount('rescues', 0);
    }

    public static function rejectedPhotos(): array
    {
        return [
            'over 8 MB' => ['proof.jpg', 8 * 1024 + 1, 'The photo must be 8 MB or smaller.'],
            'gif' => ['proof.gif', 100, 'The photo must be a JPG, PNG or WebP image.'],
        ];
    }

    public function test_upload_over_the_server_post_limit_gets_a_friendly_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->call('POST', route('rescues.store'), server: ['CONTENT_LENGTH' => PHP_INT_MAX])
            ->assertStatus(413)
            ->assertSee('That file is too large');
    }

    public function test_only_the_submitter_can_edit(): void
    {
        $involved = User::factory()->create();
        $rescue = Rescue::factory()->create();
        $rescue->setRole($involved, RescueRole::Victim);

        $this->actingAs($rescue->creator)->get(route('rescues.edit', $rescue))->assertOk();
        $this->actingAs($involved)->get(route('rescues.edit', $rescue))->assertForbidden();
        $this->actingAs($involved)->put(route('rescues.update', $rescue), [
            'happened_on' => '2026-09-01',
            'location' => 'Lake Garda',
            'role' => 'victim',
        ])->assertForbidden();
    }

    public function test_admin_edit_changes_the_submitters_role_and_keeps_people_on_older_rescues(): void
    {
        $friend = User::factory()->create();
        $rescue = Rescue::factory()->create();
        $rescue->setRole($rescue->creator, RescueRole::Victim);
        $rescue->setRole($friend, RescueRole::LineRescuer);

        $this->actingAs(User::factory()->admin()->create())->put(route('rescues.update', $rescue), [
            'happened_on' => '2026-09-01',
            'location' => 'Lake Garda',
            'role' => 'ground_rescuer',
        ])->assertRedirect(route('rescues.show', $rescue));

        $this->assertEqualsCanonicalizing(
            [[$rescue->created_by, 'ground_rescuer'], [$friend->id, 'line_rescuer']],
            $this->rolesIn($rescue),
        );
    }

    public function test_only_admins_can_delete(): void
    {
        $rescue = Rescue::factory()->create();

        $this->actingAs($rescue->creator)->delete(route('rescues.destroy', $rescue))->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->delete(route('rescues.destroy', $rescue))->assertRedirect();

        $this->assertModelMissing($rescue);
    }

    /**
     * @return list<array{int, string}>
     */
    private function rolesIn(Rescue $rescue): array
    {
        return $rescue->participants()->get()->map(fn (User $user) => [$user->id, $user->pivot->role])->all();
    }
}
