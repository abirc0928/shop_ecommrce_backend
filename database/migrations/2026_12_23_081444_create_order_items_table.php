
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();

            // Order relation
            $table->foreignId('order_id')
                ->constrained()
                ->cascadeOnDelete();

            // Original product references
            $table->foreignId('product_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();

            $table->foreignId('product_variant_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();

            // Product snapshot
            $table->string('product_name');
            $table->string('sku')->nullable();
            $table->string('size')->nullable();
            $table->string('color')->nullable();

            // Price snapshot
            $table->decimal('original_price', 10, 2);
            $table->decimal('product_discount_amount', 10, 2)->default(0);
            $table->decimal('unit_price', 10, 2);

            // Quantity and total
            $table->unsignedInteger('quantity');
            $table->decimal('line_total', 10, 2);

            $table->timestamps();

            $table->index('order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
