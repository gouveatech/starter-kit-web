<?php

declare(strict_types=1);

use GouveaTech\DataLayer\Connection;
use GouveaTech\Persistence\Migration\MigrationInterface;
use GouveaTech\Persistence\Schema\Blueprint;
use GouveaTech\Persistence\Schema\SchemaBuilder;

return new class () implements MigrationInterface {
    public function up(Connection $connection): void
    {
        (new SchemaBuilder($connection))->create('users', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->references('tenants')->onDelete('cascade');
            $table->string('name', 160);
            $table->string('email', 190)->unique();
            $table->string('password_hash', 255);
            $table->string('role', 32);
            $table->integer('version')->default(1);
            $table->boolean('active')->default(true);
        });
    }

    public function down(Connection $connection): void
    {
        (new SchemaBuilder($connection))->dropIfExists('users');
    }
};
