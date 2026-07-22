<?php

namespace App\Config;

enum EpilogGenerator: string
{
    case PROCESSES = 'Processes';
    case G2 = 'G2';
    case FUSION = 'Fusion';
    case LEGACY = 'Legacy';
}
