<?php

declare(strict_types=1);

namespace Earjon\Rendering;

enum RenderingMode: string
{
    case SSR = 'ssr';
    case CSR = 'csr';
    case HYBRID = 'hybrid';
}
