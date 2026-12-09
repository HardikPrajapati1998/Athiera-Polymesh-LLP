<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('modules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('modules')->nullOnDelete();
            $table->string('name', 150);
            $table->string('code', 100)->unique();
            $table->text('description')->nullable();
            $table->string('icon', 100)->nullable();
            $table->string('route_prefix', 150)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['parent_id', 'sort_order']);
        });

        $legacyModules = DB::table('permissions')->select('module')->distinct()->orderBy('module')->pluck('module');
        $moduleIds = [];

        foreach ($legacyModules as $sortOrder => $legacyModule) {
            $code = Str::slug($legacyModule) ?: 'general';
            if (strlen($code) > 100) {
                $code = substr($code, 0, 91).'-'.substr(hash('sha256', $legacyModule), 0, 8);
            }

            $uniqueCode = $code;
            $suffix = 2;

            while (DB::table('modules')->where('code', $uniqueCode)->exists()) {
                $uniqueCode = Str::limit($code, 94, '').'-'.$suffix;
                $suffix++;
            }

            $moduleIds[$legacyModule] = DB::table('modules')->insertGetId([
                'name' => Str::limit($legacyModule === '' ? 'General' : Str::headline($legacyModule), 150, ''),
                'code' => $uniqueCode,
                'sort_order' => $sortOrder,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Schema::table('permissions', function (Blueprint $table): void {
            $table->foreignId('module_id')->nullable()->after('module')->constrained('modules')->restrictOnDelete();
            $table->foreignId('parent_permission_id')->nullable()->after('module_id')->constrained('permissions')->nullOnDelete();
            $table->unsignedInteger('sort_order')->default(0)->after('parent_permission_id');
        });

        foreach ($moduleIds as $legacyModule => $moduleId) {
            DB::table('permissions')->where('module', $legacyModule)->update(['module_id' => $moduleId]);
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->string('employee_id', 100)->nullable()->unique()->after('email');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['employee_id']);
            $table->dropColumn('employee_id');
        });

        Schema::table('permissions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('parent_permission_id');
            $table->dropConstrainedForeignId('module_id');
            $table->dropColumn('sort_order');
        });

        Schema::dropIfExists('modules');
    }
};
