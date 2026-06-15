<?php
// Set the content type to JSON for the response
header('Content-Type: application/json');

// Include necessary files and start session
require_once __DIR__ . '/../includes/functions.php';

// This is a protected endpoint, so we require the user to be logged in.
// If not, the requireLogin() function will handle the exit, preventing further execution.
requireLogin();

// Initialize the response array
$response = ['success' => false, 'message' => 'An unknown error occurred.'];

try {
    // Get the current user's data
    $currentUser = getCurrentUser();
    if (!$currentUser) {
        // This should theoretically not be reached due to requireLogin(), but it's a good safeguard.
        throw new Exception('User not authenticated.');
    }

    // Get the user ID
    $userId = $currentUser['id'];

    // Instantiate the NotificationManager
    // The manager should be available from the $currentUser array as set up in functions.php
    $notificationManager = $currentUser['managers']['notification'];
    if (!$notificationManager) {
        throw new Exception('Notification service is unavailable.');
    }

    // Attempt to mark all notifications as read
    if ($notificationManager->markAllNotificationsAsRead($userId)) {
        // If successful, update the response
        $response['success'] = true;
        $response['message'] = 'All notifications have been marked as read.';
    } else {
        // If the method returns false, it indicates a failure
        $response['message'] = 'Failed to update notification statuses in the database.';
    }

} catch (Exception $e) {
    // Catch any exceptions and set an appropriate error message
    // In a production environment, you might want to log the error message instead of exposing it.
    // http_response_code(500); // Optional: Set a server error status code
    $response['message'] = $e->getMessage();
}

// Encode the response array into a JSON string and output it
echo json_encode($response);

// Terminate the script to ensure no other output is sent
exit();
