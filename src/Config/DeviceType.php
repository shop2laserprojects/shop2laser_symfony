<?php

namespace App\Config;

enum DeviceType: string
{
    case LASER = 'laser';
    case PLOTTER = 'plotter';
}
