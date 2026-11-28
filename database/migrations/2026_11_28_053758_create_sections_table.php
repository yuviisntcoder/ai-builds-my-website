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
       Schema::create('sections', function (Blueprint $table) {
    $table->id();
    $table->foreignId('project_id')->constrained()->cascadeOnDelete();
    $table->string('section_key'); // hero, about, services, contact
    $table->json('content'); // the text Gemini wrote, saved as JSON
    $table->unsignedSmallInteger('position')->default(0); // order on the page
    $table->timestamps();

    $table->unique(['project_id', 'section_key']); // one row per section per project
});
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sections');
    }
};
