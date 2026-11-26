<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $t) {
            $t->id();
            $t->string('slug')->unique();           // general, whitening, braces, emergency, cosmetic
            $t->string('name');                     // still stored as text on appointments.service
            $t->text('description')->nullable();
            $t->unsignedInteger('price');           // whole dollars
            $t->string('duration')->nullable();     // "45 min", "Same day"
            $t->string('icon')->nullable();         // file in storage/images, frontend path or absolute URL
            $t->boolean('active')->default(true);
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('doctors', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('speciality');
            $t->decimal('rating', 2, 1)->default(5.0);
            $t->string('image')->nullable();
            $t->json('working_hours')->nullable();  // { "mon": [["09:30","12:30"], ...], ... }
            $t->json('days_off')->nullable();       // ["2026-12-25", ...]
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doctors');
        Schema::dropIfExists('services');
    }
};
