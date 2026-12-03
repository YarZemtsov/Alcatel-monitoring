<?php
declare(strict_types=1);

// Relative redirect also works when installed under /alcatel/.
header('Cache-Control: no-store');
header('Location: public/', true, 302);
exit;
