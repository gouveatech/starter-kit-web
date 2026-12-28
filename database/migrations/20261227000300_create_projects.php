<?php

declare(strict_types=1);

use GouveaTech\DataLayer\Connection;
use GouveaTech\Persistence\Migration\MigrationInterface;
use GouveaTech\Persistence\Schema\Blueprint;
use GouveaTech\Persistence\Schema\SchemaBuilder;

/* The demonstration resource of the Admin area: every row belongs to exactly one tenant. */
return new class () implements MigrationInterface {
    public function up(Connection $connection): void
    {
        (new SchemaBuilder($connection))->create('projects', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->references('tenants')->onDelete('cascade');
            $table->string('name', 120);
            $table->string('status', 16);
            $table->index(['tenant_id', 'name']);
        });
    }

    public function down(Connection $connection): void
    {
        (new SchemaBuilder($connection))->dropIfExists('projects');
    }
};
