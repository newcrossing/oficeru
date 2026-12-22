<?php

namespace Tests\Concerns;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

/**
 * Создаёт минимальную схему БД для feature-тестов на SQLite in-memory.
 *
 * В проекте отсутствуют миграции основных таблиц (users, documents, posts...),
 * поэтому тесты строят нужные им таблицы сами и никогда не трогают рабочую БД.
 */
trait CreatesTestSchema
{
    protected function createTestSchema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('login')->nullable();
            $table->string('email')->nullable();
            $table->string('sex')->nullable();
            $table->string('city')->nullable();
            $table->string('foto')->nullable();
            $table->text('about')->nullable();
            $table->string('ip')->nullable();
            $table->boolean('notify_doc')->default(false);
            $table->boolean('notify_vst')->default(false);
            $table->boolean('notify_edit')->default(false);
            $table->float('rating')->default(0);
            $table->string('birthday')->nullable();
            $table->string('last_visit')->nullable();
            $table->string('active')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamp('unsubscribe_at')->nullable();
            $table->string('password')->nullable();
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->string('token')->nullable();
            $table->boolean('is_verified')->default(false);
            $table->string('remember_token', 100)->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('lavel_id')->nullable();
            $table->string('name')->nullable();
            $table->string('preamble_name')->nullable();
            $table->string('nomer')->nullable();
            $table->string('short_name')->nullable();
            $table->text('description')->nullable();
            $table->text('annotation')->nullable();
            $table->longText('text')->nullable();
            $table->date('date_pod')->nullable();
            $table->date('date_pub')->nullable();
            $table->date('date_vst')->nullable();
            $table->date('date_end_vst')->nullable();
            $table->date('date_npub')->nullable();
            $table->date('date_kpub')->nullable();
            $table->boolean('pub')->default(false);
            $table->boolean('notify')->default(false);
            $table->timestamp('notify_at')->nullable();
            $table->boolean('in_main')->default(false);
            $table->string('meta_title')->nullable();
            $table->string('meta_key')->nullable();
            $table->string('meta_disc')->nullable();
            $table->integer('hits')->nullable();
            $table->integer('position')->nullable();
            $table->integer('type')->nullable();
            $table->integer('num_download')->nullable();
            $table->string('status')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('lavel_id')->nullable();
            $table->string('type')->nullable();
            $table->string('name')->nullable();
            $table->longText('text')->nullable();
            $table->text('description')->nullable();
            $table->text('annotation')->nullable();
            $table->date('date_public')->nullable();
            $table->boolean('pub')->default(false);
            $table->integer('hits')->nullable();
            $table->boolean('notify')->default(false);
            $table->integer('status')->nullable();
            $table->string('meta_description')->nullable();
            $table->string('meta_title')->nullable();
            $table->boolean('in_main')->default(false);
            $table->softDeletes();
            $table->timestamps();
        });

        // соответствие database/migrations/2024_06_07_231812_create_comments_table.php
        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->text('content');
            $table->morphs('commentable');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->text('subject')->nullable();
            $table->string('url')->nullable();
            $table->string('method')->nullable();
            $table->string('ip')->nullable();
            $table->text('agent')->nullable();
            $table->string('result')->nullable();
            $table->text('info')->nullable();
            $table->text('parametrs')->nullable();
            $table->string('user_login')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        // Таблицы spatie/laravel-permission (миграции пакета не опубликованы)
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });
    }

    protected function createUser(array $attributes = []): User
    {
        $user = new User();
        $user->forceFill(array_merge([
            'name' => 'Test User',
            'email' => uniqid('user_') . '@example.test',
            'password' => bcrypt('password'),
        ], $attributes));
        $user->save();

        return $user;
    }

    protected function assignRole(User $user, string $role): void
    {
        $roleModel = Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $user->assignRole($roleModel);
    }
}
