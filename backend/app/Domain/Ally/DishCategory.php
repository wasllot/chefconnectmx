<?php

declare(strict_types=1);

namespace App\Domain\Ally;

/** Categorías de platillos/bebidas; los mixólogos y sommeliers usan bebidas y vinos. */
enum DishCategory: string
{
    case Starter = 'starter';
    case Main = 'main';
    case Dessert = 'dessert';
    case Drink = 'drink';
    case Wine = 'wine';
}
