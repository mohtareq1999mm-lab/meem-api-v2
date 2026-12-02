<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

// Legacy: users (create_users_table + 2026_09_06 + 2026_09_23 + 2026_09_22 index), address (create_marvel_tables 371-379
// + 2026_09_28), permission tables, media, personal_access_tokens.

it('creates the legacy users columns', function () {
    expect(Schema::getColumnListing('users'))->toEqualCanonicalizing([
        'id', 'name', 'email', 'email_verified_at', 'password', 'remember_token', 'type',
        'is_active', 'phone_number', 'created_at', 'updated_at', 'deleted_at', 'warehouse_id',
    ]);
});

it('keeps email nullable and unique, phone_number nullable and unique', function () {
    $columns = collect(Schema::getColumns('users'))->keyBy('name');

    expect($columns['email']['nullable'])->toBeTrue()
        ->and($columns['phone_number']['nullable'])->toBeTrue();

    $unique = collect(Schema::getIndexes('users'))->where('unique', true)->pluck('columns')->all();
    expect($unique)->toContain(['email'])->toContain(['phone_number']);
});

it('defaults type to user and is_active to true', function () {
    $columns = collect(Schema::getColumns('users'))->keyBy('name');

    expect($columns['type']['default'])->toContain('user')
        ->and((string) $columns['is_active']['default'])->toContain('1');
});

it('indexes users.created_at', function () {
    $indexed = collect(Schema::getIndexes('users'))->pluck('columns')->all();

    expect($indexed)->toContain(['created_at']);
});

it('creates the legacy address columns and customer/governorate index', function () {
    expect(Schema::getColumnListing('address'))->toEqualCanonicalizing([
        'id', 'title', 'address', 'location', 'customer_id', 'governorate_id', 'created_at', 'updated_at',
    ]);

    $indexed = collect(Schema::getIndexes('address'))->pluck('columns')->all();
    expect($indexed)->toContain(['customer_id', 'governorate_id']);
});

it('creates the permission tables with legacy roles.display_name', function () {
    foreach (['permissions', 'roles', 'model_has_permissions', 'model_has_roles', 'role_has_permissions'] as $table) {
        expect(Schema::hasTable($table))->toBeTrue();
    }
    expect(Schema::hasColumn('roles', 'display_name'))->toBeTrue();
});

it('creates the media and personal access token tables', function () {
    expect(Schema::hasTable('media'))->toBeTrue()
        ->and(Schema::hasTable('personal_access_tokens'))->toBeTrue()
        ->and(Schema::hasColumn('personal_access_tokens', 'expires_at'))->toBeTrue();
});
