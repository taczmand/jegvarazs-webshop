<?php

namespace App\Observers;

use App\Exceptions\OutOfStockException;
use App\Models\CartItem;

class CartItemObserver
{
    /**
     * Handle the CartItem "created" event.
     */
    public function created(CartItem $cartItem): void
    {
        //
    }

    /**
     * Handle the CartItem "updated" event.
     */
    public function updated(CartItem $cartItem): void
    {
        //
    }

    /**
     * Handle the CartItem "deleted" event.
     */
    public function deleted(CartItem $cartItem): void
    {
        //
    }

    /**
     * Handle the CartItem "restored" event.
     */
    public function restored(CartItem $cartItem): void
    {
        //
    }

    /**
     * Handle the CartItem "force deleted" event.
     */
    public function forceDeleted(CartItem $cartItem): void
    {
        //
    }

    public function creating(CartItem $cartItem)
    {
        $this->checkAvailability($cartItem);
    }

    public function updating(CartItem $cartItem)
    {
        $this->checkAvailability($cartItem);
    }

    protected function checkAvailability(CartItem $cartItem)
    {
        $product = $cartItem->product;

        if (!$product) {
            throw new \Exception("A termék nem található.");
        }

        if (!$product->in_stock) {
            throw new OutOfStockException("A(z) {$product->title} termék jelenleg nem rendelhető.");
        }

        if ($cartItem->quantity < 0) {
            throw new \Exception("A mennyiség nem lehet negatív.");
        }
    }
}
