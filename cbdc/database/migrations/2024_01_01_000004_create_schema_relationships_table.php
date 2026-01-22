<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('schema_relationships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->onDelete('cascade');
            $table->foreignId('from_table_id')->constrained('schema_tables')->onDelete('cascade');
            $table->foreignId('to_table_id')->constrained('schema_tables')->onDelete('cascade');
            $table->foreignId('from_column_id')->constrained('schema_columns')->onDelete('cascade');
            $table->foreignId('to_column_id')->constrained('schema_columns')->onDelete('cascade');
            $table->enum('type', ['one-to-one', 'one-to-many', 'many-to-many'])->default('one-to-many');
            $table->string('name')->nullable(); // FK constraint name
            $table->enum('on_delete', ['cascade', 'set null', 'restrict', 'no action'])->default('cascade');
            $table->enum('on_update', ['cascade', 'set null', 'restrict', 'no action'])->default('cascade');
            $table->timestamps();

            $table->index('project_id');
            $table->index(['from_table_id', 'to_table_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('schema_relationships');
    }
};
