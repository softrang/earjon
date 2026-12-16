<?php

ob_start();
echo 'partial output';
throw new RuntimeException('template failed');
