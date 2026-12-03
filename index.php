<?php
declare(strict_types=1);
// Relative redirect preserves deployments under /project/.
header('Cache-Control: no-store');
header('Location: public/', true, 302);
exit;
