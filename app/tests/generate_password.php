<?php

declare(strict_types=1);

echo "Master:\n";
echo password_hash('dummy-test-password', PASSWORD_DEFAULT);
echo "\n\n";

echo "User:\n";
echo password_hash('dummy-test-password', PASSWORD_DEFAULT);
echo "\n";