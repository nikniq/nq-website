<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A first attempt on MySQL created the table and then failed on the unique
        // index (1024 utf8mb4 chars > 3072 bytes), leaving an empty half-made table.
        Schema::dropIfExists('passkeys');

        Schema::create('passkeys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('credential_id', 512)->unique(); // base64url; 512 utf8mb4 chars stays under MySQL's 3072-byte key limit
            $table->text('public_key'); // PEM (SPKI)
            $table->integer('algorithm'); // COSE: -7 ES256, -257 RS256
            $table->unsignedBigInteger('sign_count')->default(0);
            $table->json('transports')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('passkeys');
    }
};
