<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sunrice_mcp_oauth_clients', function (Blueprint $table): void {
            $table->id();
            $table->string('client_id', 64)->unique();
            $table->string('name', 80);
            $table->json('redirect_uris');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('sunrice_mcp_oauth_codes', function (Blueprint $table): void {
            $table->id();
            $table->char('code_hash', 64)->unique();
            $table->string('client_id', 64);
            $table->string('user_id', 64);
            $table->text('redirect_uri');
            $table->string('code_challenge', 43);
            $table->string('resource');
            $table->boolean('read_only');
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });

        // Which MCP server a token made here works at. Tokens made by hand under AI access have no row.
        Schema::create('sunrice_mcp_oauth_grants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('token_id')->unique()->constrained('sunrice_ai_tokens')->cascadeOnDelete();
            $table->string('client_id', 64);
            $table->string('resource');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sunrice_mcp_oauth_grants');
        Schema::dropIfExists('sunrice_mcp_oauth_codes');
        Schema::dropIfExists('sunrice_mcp_oauth_clients');
    }
};
