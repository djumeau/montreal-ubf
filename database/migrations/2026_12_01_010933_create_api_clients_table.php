<?php

use App\Enums\Role;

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
        // Other websites that read the JSON API (e.g. the www.university-bible-fellowship.ca site).
        // A client owns Sanctum tokens (personal_access_tokens.tokenable) but has no password: it can't log in to the dashboard
        Schema::create('api_clients', function (Blueprint $table) {
            $table->id();

            $table->string('name', 100)->unique(); // e.g. "www site"

            // Highest role whose events and prayer topics the client may receive; a request can ask for less, never for more
            $table->enum('max_role', array_column(Role::cases(), 'value'))
                  ->default(Role::GUEST->value);

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('api_clients');
    }
};
