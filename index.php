<?php
/**
 * DisNaija – site entry point.
 * The public experience lives in the mobile app; the web root sends visitors to the portal login.
 */
header('Location: /login', true, 302);
exit;
