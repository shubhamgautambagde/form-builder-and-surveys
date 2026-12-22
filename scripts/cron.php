<?php
declare(strict_types=1);
// Cron (daily): php scripts/cron.php — prunes old login attempts/webhook logs, reports closed forms.
require dirname(__DIR__).'/app/bootstrap.php';
q('DELETE FROM login_attempts WHERE created_at<?',[gmdate('Y-m-d H:i:s',time()-30*86400)]);
q('DELETE FROM webhook_logs WHERE created_at<?',[gmdate('Y-m-d H:i:s',time()-90*86400)]);
$closed=(int)one("SELECT COUNT(*) c FROM forms WHERE status='published' AND closes_at IS NOT NULL AND closes_at<?",[now()])['c'];
echo "Pruned old logs. $closed published form(s) past their close date (blocked on access).\n";
