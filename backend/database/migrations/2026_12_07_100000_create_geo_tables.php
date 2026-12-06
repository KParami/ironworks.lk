<?php

use App\Domain\Geo\Support\SriLankaGeo;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reference data: provinces and districts with stable ISO codes (GEO-01). Later tables (service
 * areas, jobs, listings) reference districts.code. Which districts are OPEN is a setting, not data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provinces', function (Blueprint $table) {
            $table->string('code', 8)->primary();
            $table->string('name_en', 60);
            $table->string('name_si', 60);
            $table->string('name_ta', 60);
            $table->unsignedSmallInteger('sort');
        });
        Schema::create('districts', function (Blueprint $table) {
            $table->string('code', 8)->primary();
            $table->string('province_code', 8);
            $table->foreign('province_code')->references('code')->on('provinces')->restrictOnDelete();
            $table->string('name_en', 60);
            $table->string('name_si', 60);
            $table->string('name_ta', 60);
            $table->unsignedSmallInteger('sort');
        });

        $i = 0;
        foreach (SriLankaGeo::PROVINCES as $code => $n) {
            DB::table('provinces')->insert(['code' => $code, 'name_en' => $n['en'], 'name_si' => $n['si'], 'name_ta' => $n['ta'], 'sort' => ++$i]);
        }
        $i = 0;
        foreach (SriLankaGeo::DISTRICTS as $code => $d) {
            DB::table('districts')->insert(['code' => $code, 'province_code' => $d['province'], 'name_en' => $d['en'], 'name_si' => $d['si'], 'name_ta' => $d['ta'], 'sort' => ++$i]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('districts');
        Schema::dropIfExists('provinces');
    }
};
