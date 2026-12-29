<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// All times are seconds since 1970. No keys to the tables of the panel: they would lock its servers and people while ours are made. What belonged to
// a server or a person goes with it, see TeamsProvider.
return new class extends Migration
{
    private const array TABLES = ['log', 'todo', 'held', 'guests', 'keys', 'lines', 'people', 'teams', 'places', 'groups', 'owners', 'options'];

    public function up(): void
    {
        Schema::create('teams_options', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->text('value');
        });
        DB::table('teams_options')->insert(['id' => 1, 'value' => '{}']);
        // One row for each person who has a map. It is locked for every change of that map.
        Schema::create('teams_owners', function (Blueprint $table): void {
            $table->unsignedInteger('user_id')->primary();
            $table->unsignedInteger('version')->default(0);
            // Stopped by an administrator: this map gives nothing.
            $table->unsignedBigInteger('stopped_at')->nullable();
        });
        Schema::create('teams_groups', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('owner_id')->index();
            $table->string('name', 60);
            // All servers of the owner, also those that are still to come.
            $table->boolean('every')->default(false);
        });
        Schema::create('teams_places', function (Blueprint $table): void {
            $table->foreignId('group_id')->constrained('teams_groups')->cascadeOnDelete();
            $table->unsignedInteger('server_id')->index();
            $table->primary(['group_id', 'server_id']);
        });
        Schema::create('teams_teams', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('owner_id')->index();
            $table->string('name', 60);
            // One person who stands on the map alone.
            $table->boolean('solo')->default(false);
        });
        Schema::create('teams_people', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained('teams_teams')->cascadeOnDelete();
            $table->unsignedInteger('user_id')->index();
            // May take people into this team and out of it.
            $table->boolean('leads')->default(false);
            $table->unsignedBigInteger('until')->nullable()->index();
            $table->unsignedBigInteger('told_at')->nullable();
            $table->unsignedBigInteger('added_at');
            $table->unique(['team_id', 'user_id']);
        });
        Schema::create('teams_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained('teams_teams')->cascadeOnDelete();
            $table->foreignId('group_id')->constrained('teams_groups')->cascadeOnDelete();
            $table->json('rights');
            $table->unsignedInteger('version')->default(1);
            $table->unique(['team_id', 'group_id']);
        });
        Schema::create('teams_keys', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('owner_id')->index();
            $table->string('name', 60);
            // Only what SHA-256 makes of the key. The key itself is shown once and stored nowhere.
            $table->char('hash', 64)->unique();
            $table->unsignedBigInteger('group_id')->nullable()->index();
            $table->unsignedInteger('server_id')->nullable()->index();
            $table->json('rights');
            $table->unsignedInteger('uses');
            $table->unsignedInteger('used')->default(0);
            $table->unsignedBigInteger('made_at');
            $table->unsignedBigInteger('ends_at');
            $table->unsignedBigInteger('ended_at')->nullable()->index();
        });
        Schema::create('teams_guests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('key_id')->constrained('teams_keys')->cascadeOnDelete();
            $table->unsignedInteger('user_id')->index();
            $table->unsignedBigInteger('came_at');
            $table->unsignedBigInteger('gone_at')->nullable();
            $table->unique(['key_id', 'user_id']);
        });
        // What of a person's rights on a server came from here, and what somebody gave by hand. See Hand.
        Schema::create('teams_held', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('server_id');
            $table->unsignedInteger('user_id')->index();
            $table->json('hand');
            $table->boolean('stood')->default(false);
            $table->json('given');
            $table->json('off');
            $table->boolean('out')->default(false);
            // As the panel had it when we last wrote. Empty: there was no entry.
            $table->json('wrote')->nullable();
            $table->unsignedBigInteger('ends_at')->nullable()->index();
            $table->string('trouble', 200)->nullable();
            $table->unsignedBigInteger('looked_at')->default(0)->index();
            $table->unique(['server_id', 'user_id']);
        });
        // What still has to be put right in the panel. Written together with the change itself, so nothing is lost when something breaks off.
        Schema::create('teams_todo', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('server_id');
            $table->unsignedInteger('user_id')->index();
            $table->unsignedInteger('actor_id')->nullable();
            // Taking comes before giving.
            $table->boolean('takes')->default(false);
            $table->unsignedInteger('turn')->default(1);
            $table->unsignedSmallInteger('tries')->default(0);
            $table->unsignedBigInteger('try_at');
            $table->unique(['server_id', 'user_id']);
            $table->index(['try_at', 'takes']);
        });
        Schema::create('teams_log', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('owner_id');
            $table->unsignedInteger('actor_id')->nullable();
            // The name as it was: the person may be gone later.
            $table->string('actor', 191)->nullable();
            $table->string('what', 30);
            $table->json('facts');
            $table->unsignedBigInteger('at')->index();
            $table->index(['owner_id', 'id']);
        });
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::dropIfExists("teams_$table");
        }
    }
};
