<?php

namespace Tests\Feature\Teams;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FriendCodeTest extends TestCase
{
    use RefreshDatabase;

    private const CODE_PATTERN = '/^PD-[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{4}-[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{4}$/';

    private User $ana;

    private User $luis;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173/',
        ]);

        $this->ana = User::factory()->create([
            'name' => 'Ana Pérez',
            'email' => 'ana@ejemplo.com',
            'friend_code' => 'PD-AAAA-AAAA',
        ]);
        $this->luis = User::factory()->create([
            'name' => 'Luis Gómez',
            'email' => 'luis@ejemplo.com',
            'friend_code' => 'PD-BBBB-BBBB',
        ]);
    }

    public function test_user_can_regenerate_their_friend_code(): void
    {
        $response = $this->actingAs($this->ana, 'web')->postJson('/api/friend-code/regenerate');

        $response->assertOk()
            ->assertJsonPath('data.id', $this->ana->id)
            ->assertJsonPath('data.email', 'ana@ejemplo.com');

        $newCode = $response->json('data.friend_code');

        $this->assertMatchesRegularExpression(self::CODE_PATTERN, $newCode);
        $this->assertNotSame('PD-AAAA-AAAA', $newCode);
        $this->assertSame($newCode, $this->ana->fresh()->friend_code);
        $this->assertDatabaseMissing('users', ['friend_code' => 'PD-AAAA-AAAA']);
    }

    public function test_old_code_stops_working_and_new_code_can_be_used_to_add_the_companion(): void
    {
        $this->actingAs($this->ana, 'web');
        $newCode = $this->postJson('/api/friend-code/regenerate')->assertOk()->json('data.friend_code');

        Auth::forgetGuards();
        $this->actingAs($this->luis, 'web');

        $this->postJson('/api/companions', ['code' => 'PD-AAAA-AAAA'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.code.0', 'No encontramos a ningún usuario con ese código.');

        $this->postJson('/api/companions', ['code' => $newCode])
            ->assertCreated()
            ->assertJsonPath('data.id', $this->ana->id)
            ->assertJsonPath('data.name', 'Ana Pérez')
            ->assertJsonMissingPath('data.email');

        $this->assertDatabaseHas('companions', ['user_id' => $this->luis->id, 'companion_id' => $this->ana->id]);
        $this->assertDatabaseHas('companions', ['user_id' => $this->ana->id, 'companion_id' => $this->luis->id]);
    }

    public function test_regenerating_the_code_keeps_existing_companions(): void
    {
        $now = now();
        DB::table('companions')->insert([
            ['user_id' => $this->ana->id, 'companion_id' => $this->luis->id, 'created_at' => $now, 'updated_at' => $now],
            ['user_id' => $this->luis->id, 'companion_id' => $this->ana->id, 'created_at' => $now, 'updated_at' => $now],
        ]);

        $this->actingAs($this->ana, 'web')
            ->postJson('/api/friend-code/regenerate')
            ->assertOk();

        $this->assertDatabaseCount('companions', 2);

        $this->getJson('/api/companions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->luis->id);
    }

    public function test_guest_cannot_regenerate_a_friend_code(): void
    {
        $this->postJson('/api/friend-code/regenerate')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'No has iniciado sesión.');

        $this->assertSame('PD-AAAA-AAAA', $this->ana->fresh()->friend_code);
    }
}
