<?php

namespace App\Enums;

enum StockMovementType: string
{
    case Sale = 'sale';
    case Adjustment = 'adjustment';
}
