<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Meter photos a sale was recorded from (web upload or WhatsApp bot).
        // Payment receipts stay in sale__reciepts.
        Schema::create('sale_photos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id')->index();
            $table->string('kind', 16)->default('closing'); // closing | opening
            $table->string('image_path');
            $table->string('source', 16)->default('web'); // web | whatsapp
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_photos');
    }
};
