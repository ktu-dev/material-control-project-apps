<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('material_request_edits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('material_request_id')->constrained()->cascadeOnDelete();
            $t->foreignId('requested_by')->constrained('users');
            $t->dateTime('old_tanggal_request');
            $t->json('old_items');
            $t->dateTime('tanggal_request');
            $t->json('items');
            $t->string('status', 10)->default('pending')->index();
            $t->foreignId('reviewed_by')->nullable()->constrained('users');
            $t->timestamp('reviewed_at')->nullable();
            $t->string('review_note', 255)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('material_request_edits');
    }
};
