<?php

declare(strict_types=1);

use GouveaTech\DataLayer\Connection;
use GouveaTech\Persistence\Migration\MigrationInterface;
use GouveaTech\Persistence\Schema\Blueprint;
use GouveaTech\Persistence\Schema\SchemaBuilder;

return new class () implements MigrationInterface {
    public function up(Connection $connection): void
    {
        (new SchemaBuilder($connection))->create('auth_attempts', static function (Blueprint $table): void {
            $table->id();
            $table->string('bucket', 64)->unique();
            $table->integer('attempts');
            $table->bigInteger('window_start');
        });
    }

    public function down(Connection $connection): void
    {
        (new SchemaBuilder($connection))->dropIfExists('auth_attempts');
    }
};
