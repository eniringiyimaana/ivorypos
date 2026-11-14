<?php
require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/modules/purchases/debit_notes.php');
    exit;
}

$noteId = (int)($_POST['id'] ?? 0);

if (!$noteId) {
    $_SESSION['flash_message'] = 'Invalid debit note ID';
    $_SESSION['flash_type'] = 'error';
    header('Location: ' . BASE_URL . '/modules/purchases/debit_notes.php');
    exit;
}

$db = getDB();

try {
    $stmt = $db->prepare("UPDATE debit_notes SET status = 'approved', updated_at = NOW() WHERE id = ? AND status = 'draft'");
    $stmt->execute([$noteId]);
    
    if ($stmt->rowCount() > 0) {
        // Get note number for logging
        $noteStmt = $db->prepare("SELECT debit_note_number FROM debit_notes WHERE id = ?");
        $noteStmt->execute([$noteId]);
        $noteNumber = $noteStmt->fetchColumn();
        
        logActivity('Approve', 'Debit Note', "Approved debit note $noteNumber");
        $_SESSION['flash_message'] = 'Debit note approved successfully';
        $_SESSION['flash_type'] = 'success';
    } else {
        $_SESSION['flash_message'] = 'Debit note not found or already approved';
        $_SESSION['flash_type'] = 'warning';
    }
} catch (Exception $e) {
    $_SESSION['flash_message'] = 'Error approving debit note: ' . $e->getMessage();
    $_SESSION['flash_type'] = 'error';
}

header('Location: ' . BASE_URL . '/modules/purchases/debit_note_view.php?id=' . $noteId);
exit;