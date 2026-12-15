<?php
// Send visitors from the domain root to the existing login page.
header('Location: /index/index.html', true, 302);
exit;
