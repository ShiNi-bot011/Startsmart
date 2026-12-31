<?php
// backend/config/task_context_helper.php
// Shared helper for the 4-mode context input (Manual typing, Voice dump, PDF/Excel upload, Group chat history)
// used in obstacles.php and request_hint.php.

require_once __DIR__ . '/ci_parser.php';

/**
 * Parses uploaded PDF/XLSX/CSV and Chat History (.txt or pasted) from $_FILES and $_POST.
 * Returns ['pdfBytes' => ?string, 'pdfName' => string, 'docText' => string, 'chatText' => string, 'error' => string].
 */
function tc_parseUploadedContext(array $files, array $post): array
{
    $out = [
        'pdfBytes' => null,
        'pdfName'  => '',
        'docText'  => '',
        'chatText' => trim((string) ($post['chat_history_text'] ?? '')),
        'error'    => '',
    ];

    // 1. Uploaded PDF or Excel/CSV file
    if (isset($files['context_doc']) && $files['context_doc']['error'] === UPLOAD_ERR_OK) {
        $name = $files['context_doc']['name'];
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, ['pdf', 'xlsx', 'csv', 'txt'], true)) {
            $out['error'] = 'Attachment must be a .pdf, .xlsx, .csv, or .txt file.';
            return $out;
        }
        if ($files['context_doc']['size'] > 8 * 1024 * 1024) {
            $out['error'] = 'Attached file must be under 8 MB.';
            return $out;
        }
        $bytes = file_get_contents($files['context_doc']['tmp_name']);
        if ($ext === 'pdf') {
            $out['pdfBytes'] = $bytes;
            $out['pdfName'] = $name;
        } elseif ($ext === 'xlsx') {
            $out['docText'] = ci_extractTextFromXlsx($bytes);
            $out['pdfName'] = $name;
        } else {
            $out['docText'] = substr($bytes, 0, 18000);
            $out['pdfName'] = $name;
        }
    }

    // 2. Uploaded Chat History (.txt export)
    if (isset($files['chat_history_file']) && $files['chat_history_file']['error'] === UPLOAD_ERR_OK) {
        $chatName = $files['chat_history_file']['name'];
        $chatExt = strtolower(pathinfo($chatName, PATHINFO_EXTENSION));
        if ($chatExt !== 'txt') {
            $out['error'] = 'Chat history file must be a .txt export.';
            return $out;
        }
        if ($files['chat_history_file']['size'] > 2 * 1024 * 1024) {
            $out['error'] = 'Chat history file must be under 2 MB.';
            return $out;
        }
        $chatContent = trim((string) file_get_contents($files['chat_history_file']['tmp_name']));
        if ($chatContent !== '') {
            // Keep the most recent ~8,000 characters of group chat
            if (strlen($chatContent) > 8000) {
                $chatContent = "...(older messages omitted)...\n" . substr($chatContent, -8000);
            }
            $out['chatText'] = trim($chatContent . "\n" . $out['chatText']);
        }
    }

    return $out;
}
