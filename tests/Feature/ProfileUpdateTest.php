<?php

namespace Tests\Feature;

use Tests\Concerns\CreatesTestSchema;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use CreatesTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTestSchema();
    }

    public function testGuestCannotUpdateProfile(): void
    {
        $response = $this->post('/profile', ['name' => 'Hacker']);

        $response->assertStatus(403);
    }

    public function testUserWithoutRoleCannotUpdateProfile(): void
    {
        $user = $this->createUser();

        $response = $this->actingAs($user)->post('/profile', ['name' => 'Hacker']);

        $response->assertStatus(403);
    }

    public function testUserCanUpdateOwnName(): void
    {
        $user = $this->createUser(['name' => 'Old Name']);
        $this->assignRole($user, 'user');

        $response = $this->actingAs($user)->post('/profile', ['name' => 'New Name']);

        $response->assertStatus(302);
        $this->assertSame('New Name', $user->fresh()->name);
    }

    public function testSensitiveFieldsCannotBeMassAssigned(): void
    {
        $user = $this->createUser([
            'email' => 'victim@example.test',
            'token' => 'original-token',
            'is_verified' => 0,
        ]);
        $this->assignRole($user, 'user');

        $response = $this->actingAs($user)->post('/profile', [
            'name' => 'Updated Name',
            'email' => 'attacker@evil.test',
            'token' => 'evil-token',
            'is_verified' => 1,
        ]);

        $response->assertStatus(302);

        $fresh = $user->fresh();
        $this->assertSame('Updated Name', $fresh->name);
        $this->assertSame('victim@example.test', $fresh->email);
        $this->assertSame('original-token', $fresh->token);
        $this->assertSame(0, (int) $fresh->is_verified);
    }
}
