<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('author_channel_ratings', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('author_channel_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedTinyInteger('rating');
            $table->timestamps();

            $table->unique(['author_channel_id', 'user_id'], 'ac_ratings_channel_user_unique');
            $table->index('user_id');
        });
    }

    public function down()
    {
        Schema::dropIfExists('author_channel_ratings');
    }
};
