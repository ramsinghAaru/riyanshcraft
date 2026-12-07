<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (! Schema::hasColumn('products', 'views_count')) {
                $table->unsignedBigInteger('views_count')->default(0)->after('rating_count')->index();
            }
            if (! Schema::hasColumn('products', 'likes_count')) {
                $table->unsignedBigInteger('likes_count')->default(0)->after('views_count')->index();
            }
        });

        Schema::table('shops', function (Blueprint $table) {
            if (! Schema::hasColumn('shops', 'views_count')) {
                $table->unsignedBigInteger('views_count')->default(0)->after('rating_count')->index();
            }
            if (! Schema::hasColumn('shops', 'likes_count')) {
                $table->unsignedBigInteger('likes_count')->default(0)->after('views_count')->index();
            }
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->dropForeign(['product_id']);
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->unsignedBigInteger('product_id')->nullable()->change();
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            if (! Schema::hasColumn('reviews', 'vendor_reply')) {
                $table->text('vendor_reply')->nullable()->after('is_approved');
            }
            if (! Schema::hasColumn('reviews', 'vendor_replied_at')) {
                $table->timestamp('vendor_replied_at')->nullable()->after('vendor_reply');
            }
            if (! Schema::hasColumn('reviews', 'admin_note')) {
                $table->string('admin_note', 255)->nullable()->after('vendor_replied_at');
            }
            if (! Schema::hasColumn('reviews', 'moderated_by')) {
                $table->foreignId('moderated_by')->nullable()->after('admin_note')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('reviews', 'moderated_at')) {
                $table->timestamp('moderated_at')->nullable()->after('moderated_by');
            }
        });

        if (! Schema::hasTable('shop_likes')) {
            Schema::create('shop_likes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['user_id', 'shop_id']);
            });
        }

        if (! Schema::hasTable('engagement_daily_metrics')) {
            Schema::create('engagement_daily_metrics', function (Blueprint $table) {
                $table->id();
                $table->date('metric_date')->index();
                $table->foreignId('vendor_profile_id')->constrained()->cascadeOnDelete();
                $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
                $table->string('entity_type', 20);
                $table->unsignedBigInteger('entity_id');
                $table->unsignedInteger('views_count')->default(0);
                $table->unsignedInteger('likes_count')->default(0);
                $table->unsignedInteger('reviews_count')->default(0);
                $table->timestamps();

                $table->unique(['metric_date', 'entity_type', 'entity_id'], 'engagement_daily_unique');
                $table->index(['vendor_profile_id', 'metric_date'], 'engagement_vendor_date_idx');
            });
        }

        // Backfill product likes_count from wishlists
        $wishlistCounts = DB::table('wishlists')
            ->select('product_id', DB::raw('COUNT(*) as total'))
            ->groupBy('product_id')
            ->get();

        foreach ($wishlistCounts as $row) {
            DB::table('products')->where('id', $row->product_id)->update(['likes_count' => (int) $row->total]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('engagement_daily_metrics');
        Schema::dropIfExists('shop_likes');

        Schema::table('reviews', function (Blueprint $table) {
            $cols = array_filter(
                ['vendor_reply', 'vendor_replied_at', 'admin_note', 'moderated_at'],
                fn ($c) => Schema::hasColumn('reviews', $c)
            );
            if (Schema::hasColumn('reviews', 'moderated_by')) {
                $table->dropConstrainedForeignId('moderated_by');
            }
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('shops', function (Blueprint $table) {
            $cols = array_filter(['views_count', 'likes_count'], fn ($c) => Schema::hasColumn('shops', $c));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('products', function (Blueprint $table) {
            $cols = array_filter(['views_count', 'likes_count'], fn ($c) => Schema::hasColumn('products', $c));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
