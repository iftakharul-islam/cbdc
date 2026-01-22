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
        Schema::create('schema_columns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schema_table_id')->constrained('schema_tables')->onDelete('cascade');
            $table->string('name');
            $table->string('type'); // varchar, int, bigint, text, etc.
            $table->string('length')->nullable(); // For varchar(255), decimal(10,2), etc.
            $table->boolean('nullable')->default(false);
            $table->string('default_value')->nullable();
            $table->boolean('is_primary_key')->default(false);
            $table->boolean('is_unique')->default(false);
            $table->boolean('is_auto_increment')->default(false);
            $table->boolean('is_unsigned')->default(false);
            $table->text('comment')->nullable();
            $table->integer('order')->default(0);
            $table->timestamps();

            $table->unique(['schema_table_id', 'name']);
            $table->index(['schema_table_id', 'order']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('schema_columns');
    }
};
