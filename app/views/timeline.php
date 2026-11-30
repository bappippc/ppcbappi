<?php
function render_timeline(array $items): void
{
    if (!$items) {
        echo '<p class="muted small">Nothing yet.</p>';
        return;
    }
    echo '<ul class="timeline">';
    foreach ($items as $it) {
        $who = user_name($it['user_id']) ?: 'System';
        if ($it['kind'] === 'note') {
            echo '<li class="tl-note">' . avatar($who) . '<div><div class="tl-meta"><b>' . e($who) . '</b> <span class="muted">' . e(time_ago($it['at'])) . '</span></div><div class="prose">' . rich($it['text']) . '</div></div></li>';
        } else {
            echo '<li class="tl-act"><span class="tl-dot"></span><div class="small"><b>' . e($who) . '</b> ' . e($it['text']) . ' <span class="muted">· ' . e(time_ago($it['at'])) . '</span></div></li>';
        }
    }
    echo '</ul>';
}
