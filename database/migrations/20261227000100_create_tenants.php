<?php

declare(strict_types=1);

use GouveaTech\DataLayer\Connection;
use GouveaTech\Persistence\Migration\MigrationInterface;
use GouveaTech\Persistence\Schema\Blueprint;
use GouveaTech\Persistence\Schema\SchemaBuilder;

return new class () implements MigrationInterface {
    public function up(Connection $connection): void
    {
        (new SchemaBuilder($connection))->create('tenants', static function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 64)->unique();
            $table->string('name', 160);
            $table->boolean('active')->default(true);
        });
    }

    public function down(Connection $connection): void
    {
        (new SchemaBuilder($connection))->dropIfExists('tenants');
    }
};
