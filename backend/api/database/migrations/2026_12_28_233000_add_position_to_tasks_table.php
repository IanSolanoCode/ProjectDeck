<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->unsignedInteger('position')->default(0)->after('status');
        });

        // Backfill: dentro de cada proyecto y estado, posiciones 0..n-1 por antigüedad.
        $tasks = DB::table('tasks')
            ->orderBy('project_id')
            ->orderBy('status')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'project_id', 'status']);

        $next = [];

        foreach ($tasks as $task) {
            $key = $task->project_id.'|'.$task->status;
            $position = $next[$key] ?? 0;

            DB::table('tasks')->where('id', $task->id)->update(['position' => $position]);

            $next[$key] = $position + 1;
        }

        Schema::table('tasks', function (Blueprint $table) {
            // Se conserva (project_id, status): lo necesita la clave foránea de project_id.
            // El índice nuevo acelera las consultas del tablero por carril y posición.
            $table->index(['project_id', 'status', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['project_id', 'status', 'position']);
            $table->dropColumn('position');
        });
    }
};
