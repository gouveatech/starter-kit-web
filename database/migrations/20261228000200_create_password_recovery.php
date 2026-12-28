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
        $schema->create('password_resets', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->references('users')->onDelete('cascade');
            $table->string('token_digest', 64)->unique();
            $table->string('context', 64);
            $table->string('credential_version', 32);
            $table->bigInteger('expires_at');
            $table->unique(['user_id']);
        });
        $schema->create('mail_outbox', static function (Blueprint $table): void {
            $table->id();
            $table->string('record', 32)->unique();
            $table->text('payload');
            $table->bigInteger('expires_at');
            $table->integer('attempts');
            $table->bigInteger('claimed_at');
        });
    }

    public function down(Connection $connection): void
    {
        $schema = new SchemaBuilder($connection);
        $schema->dropIfExists('mail_outbox');
        $schema->dropIfExists('password_resets');
    }
};
