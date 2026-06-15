<?php
// ฟังก์ชันช่วยเหลือทั่วไป
function sanitize($data) {
    return htmlspecialchars(strip_tags(trim($data)));
}

function redirect($url) {
    header("Location: $url");
    exit();
}

function showAlert($message, $type = 'info') {
    return "<div class='alert alert-$type'>$message</div>";
}
?>