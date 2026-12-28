<?php

declare(strict_types=1);

use GouveaTech\DataLayer\Connection;
use GouveaTech\Persistence\Migration\MigrationInterface;
use GouveaTech\Persistence\Schema\Blueprint;
use GouveaTech\Persistence\Schema\SchemaBuilder;

return new class () implements MigrationInterface {
    public function up(Connection $connection): void
    {
        $schema = new SchemaBuilder($connection);
        $schema->create('user_two_factor', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->references('users')->onDelete('cascade');
            // Both secrets are encrypted by App\Security\SecretBox.
            $table->text('secret')->nullable();
            $table->text('pending_secret')->nullable();
            $table->bigInteger('pending_at')->nullable();
            $table->bigInteger('enabled_at')->nullable();
            $table->bigInteger('last_step')->default(0);
            $table->unique(['user_id']);
        });
        $schema->create('recovery_codes', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->references('users')->onDelete('cascade');
            $table->string('code_hash', 64);
            $table->bigInteger('used_at')->nullable();
            $table->unique(['user_id', 'code_hash']);
        });
    }

    public function down(Connection $connection): void
    {
        $schema = new SchemaBuilder($connection);
        $schema->dropIfExists('recovery_codes');
        $schema->dropIfExists('user_two_factor');
    }
};
