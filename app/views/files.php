<?php
function render_files(array $files, string $type, int $id, bool $canUpload = true): void
{
    foreach ($files as $f) {
        echo '<div class="mini-row"><a href="' . e(url('files', ['a' => 'download', 'id' => $f['id']])) . '">' . icon('paperclip') . ' ' . e(excerpt($f['original_name'], 34)) . '</a>'
            . '<small class="muted">' . e(human_size((int)$f['size_bytes'])) . ' · ' . e(user_name($f['uploaded_by'])) . '</small>';
        if (is_staff() && (can('delete') || (int)$f['uploaded_by'] === uid())) {
            echo '<form method="post" action="' . e(url('files')) . '" data-confirm="Delete this file?">' . csrf_field()
                . '<input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="' . (int)$f['id'] . '">'
                . '<button class="icon-btn" title="Delete">' . icon('x') . '</button></form>';
        }
        echo '</div>';
    }
    if (!$files) {
        echo '<p class="muted small">No files.</p>';
    }
    if ($canUpload) {
        echo '<form method="post" action="' . e(url('files')) . '" enctype="multipart/form-data" class="upload-form">' . csrf_field()
            . '<input type="hidden" name="action" value="upload"><input type="hidden" name="entity_type" value="' . e($type) . '"><input type="hidden" name="entity_id" value="' . $id . '">'
            . '<input type="file" name="file" required data-autosubmit-file><span class="muted small">Max 25 MB</span></form>';
    }
}
