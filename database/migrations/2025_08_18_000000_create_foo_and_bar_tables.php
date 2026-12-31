<?php

use App\system\Database\Migration;
use App\system\Database\Schema;
use App\system\Database\Table;

// The sample tables. Both use soft deletion; deleting a foo does not delete its bars.
return new class implements Migration {
    public function up(PDO $pdo): void {
        $schema = new Schema($pdo);
        $schema->create('foo', static function (Table $table): void {
            $table->id();
            $table->string('message', 150);
            $table->timestamps();
            $table->index('idx_foo_deleted_id', 'deleted_at', 'id');
        });
        $schema->create('bar', static function (Table $table): void {
            $table->id();
            $table->references('foo_id', 'foo');
            $table->string('comment', 150);
            $table->timestamps();
            $table->index('idx_bar_deleted_id', 'deleted_at', 'id');
            $table->index('idx_bar_foo_deleted_id', 'foo_id', 'deleted_at', 'id');
        });
    }

    public function down(PDO $pdo): void {
        // Drop the child table first because of the foreign key.
        $schema = new Schema($pdo);
        $schema->drop('bar');
        $schema->drop('foo');
    }
};
