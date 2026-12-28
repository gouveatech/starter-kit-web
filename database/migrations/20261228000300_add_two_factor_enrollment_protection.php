<?php

declare(strict_types=1);

use GouveaTech\DataLayer\Connection;
use GouveaTech\Persistence\Migration\MigrationInterface;
use GouveaTech\Persistence\Schema\Blueprint;
use GouveaTech\Persistence\Schema\SchemaBuilder;

return new class () implements MigrationInterface {
    public function up(Connection $connection): void
    {
        (new SchemaBuilder($connection))->table('user_two_factor', static function (Blueprint $table): void {
            $table->string('enrollment_code_hash', 64)->nullable();
            $table->string('pending_session_hash', 64)->nullable();
        });
    }

    public function down(Connection $connection): void
    {
        (new SchemaBuilder($connection))->table('user_two_factor', static function (Blueprint $table): void {
            $table->dropColumn('pending_session_hash');
            $table->dropColumn('enrollment_code_hash');
        });
    }
};
