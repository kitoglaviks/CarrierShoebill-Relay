<?php
require_once __DIR__.'/../src/policy.php';
function check_case(bool $value): void {
    if (!$value) throw new Exception('Policy test failed');
}
check_case(cs_accept('open', '', ''));
check_case(!cs_accept('closed', '', ''));
check_case(!cs_accept('typo', '', ''));
check_case(!cs_accept('invite', '', ''));
check_case(!cs_accept('invite', hash('sha256','example'), 'other'));
check_case(cs_accept('invite', hash('sha256','example'), 'example'));
check_case(cs_expiry(500, 530) === 530);
check_case(cs_expiry(500, 999999) === 4100);
check_case(cs_expiry(500, 0) === 4100);
echo "9 checks passed\n";
