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
        Schema::create('schema_indexes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schema_table_id')->constrained('schema_tables')->onDelete('cascade');
            $table->string('name');
            $table->enum('type', ['index', 'unique', 'fulltext', 'spatial'])->default('index');
            $table->json('columns'); // Array of column names
            $table->timestamps();

            $table->unique(['schema_table_id', 'name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('schema_indexes');
    }
};
