<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use App\Enum\SocialTypesEnum;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('socials', function (Blueprint $table) {
            $table->id();
            $table->morphs('socialable');
            $table->string('value');
            $table->enum('type',[
                SocialTypesEnum::FACEBOOK->value,
                SocialTypesEnum::X->value,
                SocialTypesEnum::TIKTOK->value,
                SocialTypesEnum::YOUTUBE->value,
                SocialTypesEnum::WEBSITE->value,
                ]);
            $table->boolean('is_active');
            $table->softDeletes();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('socials');
    }
};
