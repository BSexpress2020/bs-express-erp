<?php
require_once __DIR__ . '/../includes/functions.php';
requireLogin();
$page_title = "แชทกับ AI";
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - ระบบจัดการ</title>
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Kanit:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.php">

    <style>
        .chat-container { display: flex; flex-direction: column; height: 75vh; }
        #chat-box { flex-grow: 1; overflow-y: auto; background-color: #f8f9fa; }
        .chat-message-wrapper { display: flex; margin-bottom: 0.75rem; }
        .chat-message { max-width: 80%; word-wrap: break-word; padding: 0.5rem 1rem; border-radius: 1rem; }
        .user-message .chat-message { background-color: #0d6efd; color: white; border-top-right-radius: 0.25rem; }
        .ai-message .chat-message { background-color: #e9ecef; color: #212529; border-top-left-radius: 0.25rem; }
        .initial-prompts { display: flex; flex-direction: column; justify-content: center; align-items: center; height: 100%; text-align: center; color: #6c757d; }
        .prompt-card { border: 1px solid #dee2e6; padding: 1rem; border-radius: 0.5rem; cursor: pointer; transition: background-color 0.2s; height: 100%; display: flex; flex-direction: column; justify-content: center; align-items: center;}
        .prompt-card:hover { background-color: #f8f9fa; }
        .prompt-card i { font-size: 1.5rem; margin-bottom: 0.5rem; color: #0d6efd; }
        #preview-container { padding: 0.5rem; display: none; }
        #image-preview { max-height: 100px; max-width: 150px; border-radius: 0.25rem; }
        #remove-preview-btn { font-size: 1.2rem; line-height: 1; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/_navbar.php'; ?>
    <div class="main-content-wrapper">
        <main class="container-fluid mt-4">
            <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                <h1 class="h2 mb-0"><i class="fas fa-robot"></i> <?php echo htmlspecialchars($page_title); ?></h1>
            </div>
            <div id="ai-status-bar" class="alert alert-info py-2 px-3 mb-3 d-flex align-items-center gap-2" style="font-size: 1rem;">
                <i class="fas fa-circle-notch fa-spin me-2" id="ai-status-spinner" style="display: none;"></i>
                <span id="ai-status-text">AI พร้อมใช้งาน</span>
            </div>
            
            <div class="card">
                <div class="card-body chat-container">
                    <div id="chat-box" class="p-3">
                        <div id="initial-view">
                             <div class="initial-prompts">
                                <i class="fas fa-robot fa-4x mb-3"></i>
                                <h3>ฉันช่วยอะไรคุณได้บ้าง?</h3>
                                <div class="row mt-4 w-100">
                                    <div class="col-md-3 mb-3">
                                        <div class="prompt-card" data-prompt="อธิบายสิ่งที่อยู่ในรูปภาพนี้ให้หน่อย">
                                            <i class="fas fa-image"></i>
                                            <strong>อธิบายรูปภาพ</strong>
                                            <p class="small mb-0">บอกรายละเอียดสิ่งที่เห็นในภาพ</p>
                                        </div>
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <div class="prompt-card" data-prompt="จากรูปส่วนผสมนี้ ทำเมนูอะไรได้บ้าง?">
                                            <i class="fas fa-utensils"></i>
                                            <strong>คิดเมนูอาหาร</strong>
                                            <p class="small mb-0">จากรูปภาพวัตถุดิบที่คุณมี</p>
                                        </div>
                                    </div>
                                     <div class="col-md-3 mb-3">
                                        <div class="prompt-card" data-prompt="สรุปรายการเข้ารับของวันนี้ให้หน่อย">
                                            <i class="fas fa-clipboard-list"></i>
                                            <strong>สรุปข้อมูล</strong>
                                            <p class="small mb-0">จากฐานข้อมูลของระบบ</p>
                                        </div>
                                    </div>
                                     <div class="col-md-3 mb-3">
                                        <div class="prompt-card" data-prompt="เขียนโค้ด HTML จากภาพ Wireframe นี้">
                                            <i class="fas fa-code"></i>
                                            <strong>สร้างโค้ดจากภาพ</strong>
                                            <p class="small mb-0">เปลี่ยนดีไซน์ในภาพเป็นโค้ด</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div id="preview-container" class="border-top pt-2">
                        <div class="d-flex align-items-center justify-content-between">
                            <img id="image-preview" src="" alt="Image preview">
                            <button id="remove-preview-btn" class="btn btn-sm btn-link text-danger">×</button>
                        </div>
                    </div>

                    <form id="chat-form" class="pt-3 border-top">
                        <div class="input-group">
                             <label for="file-input" class="btn btn-outline-secondary" type="button" id="file-upload-btn">
                                <i class="fas fa-paperclip"></i>
                            </label>
                            <input type="file" id="file-input" class="d-none" accept="image/*,video/*,audio/*">
                            
                            <input type="text" id="user-input" class="form-control" placeholder="พิมพ์ข้อความ หรือแนบไฟล์ แล้วถามได้เลย..." autocomplete="off">
                            
                            <button type="submit" id="send-btn" class="btn btn-primary" style="min-width: 80px;">
                                <span class="button-icon"><i class="fas fa-paper-plane"></i></span>
                                <span class="button-text">ส่ง</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </main>
    </div>

    <?php include __DIR__ . '/../includes/_footer.php'; ?>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const chatBox = document.getElementById('chat-box');
        const chatForm = document.getElementById('chat-form');
        const userInput = document.getElementById('user-input');
        const sendBtn = document.getElementById('send-btn');
        const initialView = document.getElementById('initial-view');
        // --- NEW ELEMENTS ---
        const fileInput = document.getElementById('file-input');
        const previewContainer = document.getElementById('preview-container');
        const imagePreview = document.getElementById('image-preview');
        const removePreviewBtn = document.getElementById('remove-preview-btn');
        // --- STATUS BAR ELEMENTS ---
        const aiStatusText = document.getElementById('ai-status-text');
        const aiStatusSpinner = document.getElementById('ai-status-spinner');
        const aiStatusBar = document.getElementById('ai-status-bar');

        let selectedFile = null;

        function handleFileSelect(event) {
            const file = event.target.files[0];
            if (file) {
                selectedFile = file;
                const reader = new FileReader();
                reader.onload = function(e) {
                    imagePreview.src = e.target.result;
                    previewContainer.style.display = 'block';
                }
                reader.readAsDataURL(file);
                // หากไม่มีข้อความในช่อง input ให้ใส่ข้อความตัวอย่าง
                if (!userInput.value.trim()) {
                    userInput.value = "อธิบายรูปภาพนี้";
                }
            }
        }

        function removePreview() {
            selectedFile = null;
            fileInput.value = ''; // Reset file input
            previewContainer.style.display = 'none';
            imagePreview.src = '';
        }

        fileInput.addEventListener('change', handleFileSelect);
        removePreviewBtn.addEventListener('click', removePreview);


        function appendMessage(sender, text, imageUrl = null) {
            if (initialView) initialView.style.display = 'none';

            const msgWrapper = document.createElement('div');
            msgWrapper.className = `chat-message-wrapper d-flex justify-content-${sender === 'user' ? 'end' : 'start'}`;
            
            let messageContent = '';
            // Add image preview for user message
            if (imageUrl) {
                messageContent += `<img src="${imageUrl}" alt="user image" style="max-width:200px; border-radius: 0.5rem; margin-bottom: 0.5rem; display: block;">`;
            }
            
            const sanitizedText = text.replace(/</g, "<").replace(/>/g, ">");
            messageContent += sanitizedText.replace(/\n/g, '<br>');

            const msgDiv = document.createElement('div');
            msgDiv.className = `chat-message p-2 rounded shadow-sm ${sender === 'user' ? 'bg-primary text-white' : 'bg-white'}`;
            msgDiv.innerHTML = messageContent;

            msgWrapper.appendChild(msgDiv);
            chatBox.appendChild(msgWrapper);
            chatBox.scrollTop = chatBox.scrollHeight;
        }
        
        function showTypingIndicator() {
            const typingDiv = document.createElement('div');
            typingDiv.id = 'typing-indicator';
            typingDiv.className = 'chat-message-wrapper d-flex justify-content-start';
            typingDiv.innerHTML = `<div class="chat-message p-2 bg-white rounded shadow-sm"><div class="spinner-grow spinner-grow-sm text-secondary" role="status"></div><div class="spinner-grow spinner-grow-sm text-secondary" style="animation-delay:0.2s;"></div><div class="spinner-grow spinner-grow-sm text-secondary" style="animation-delay:0.4s;"></div></div>`;
            chatBox.appendChild(typingDiv);
            chatBox.scrollTop = chatBox.scrollHeight;
        }
        function removeTypingIndicator() { document.getElementById('typing-indicator')?.remove(); }
        function setAIStatus(status, isLoading = false, isError = false, isWarning = false) {
            aiStatusText.textContent = status;
            aiStatusSpinner.style.display = isLoading ? '' : 'none';
            aiStatusBar.classList.remove('alert-info', 'alert-danger', 'alert-success', 'alert-warning');
            if (isWarning) aiStatusBar.classList.add('alert-warning');
            else if (isError) aiStatusBar.classList.add('alert-danger');
            else if (isLoading) aiStatusBar.classList.add('alert-info');
            else aiStatusBar.classList.add('alert-success');
        }
        setAIStatus('AI พร้อมใช้งาน', false, false, false);

        async function sendMessage(text) {
            // Check if there's any content to send
            if (!text && !selectedFile) return;

            setAIStatus('AI กำลังประมวลผล...', true);
            
            // Append user message with image preview if available
            appendMessage('user', text, selectedFile ? imagePreview.src : null);
            
            const formData = new FormData();
            formData.append('message', text);
            if (selectedFile) {
                formData.append('file', selectedFile);
            }

            // Clear inputs after appending
            userInput.value = '';
            removePreview();
            userInput.focus();

            sendBtn.disabled = true;
            sendBtn.querySelector('.button-icon').innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
            sendBtn.querySelector('.button-text').textContent = '';
            showTypingIndicator();

            try {
                // IMPORTANT: When using FormData with fetch, DO NOT set the 'Content-Type' header.
                // The browser will set it automatically with the correct boundary.
                const response = await fetch('<?php echo BASE_URL; ?>api/ai_chat_handler.php', {
                    method: 'POST',
                    body: formData,
                    headers: { 'Accept': 'application/json' }
                });

                removeTypingIndicator();

                if (!response.ok) {
                    const errorData = await response.json().catch(() => ({ error: `เกิดข้อผิดพลาดจากเซิร์ฟเวอร์ (${response.status})` }));
                    throw new Error(errorData.error);
                }

                const data = await response.json();
                
                if (data.limit) {
                    setAIStatus('ถึงขีดจำกัดการใช้งาน AI วันนี้ กรุณาลองใหม่พรุ่งนี้', false, false, true);
                    appendMessage('ai', 'ขออภัยค่ะ ระบบ AI ถูกใช้งานครบลิมิตสำหรับวันนี้แล้ว');
                    return;
                }

                if (data.reply) {
                    appendMessage('ai', data.reply);
                    setAIStatus('AI พร้อมใช้งาน', false, false, false);
                } else {
                    throw new Error('ไม่ได้รับการตอบกลับที่ถูกต้องจาก AI');
                }

            } catch (error) {
                console.error('Chat Error:', error);
                removeTypingIndicator();
                
                let errorMessage = error.message;
                let isWarning = false;
                if (errorMessage.toLowerCase().includes('limit') || errorMessage.toLowerCase().includes('quota')) {
                    errorMessage = 'ถึงขีดจำกัดการใช้งาน AI วันนี้ กรุณาลองใหม่พรุ่งนี้';
                    isWarning = true;
                }
                
                setAIStatus('เกิดข้อผิดพลาด: ' + errorMessage, false, !isWarning, isWarning);
                appendMessage('ai', `ขออภัยค่ะ เกิดข้อผิดพลาด: ${errorMessage}`);
            } finally {
                sendBtn.disabled = false;
                sendBtn.querySelector('.button-icon').innerHTML = '<i class="fas fa-paper-plane"></i>';
                sendBtn.querySelector('.button-text').textContent = 'ส่ง';
            }
        }

        chatForm.addEventListener('submit', (e) => {
            e.preventDefault();
            sendMessage(userInput.value.trim());
        });

        document.querySelectorAll('.prompt-card').forEach(card => {
            card.addEventListener('click', () => {
                const promptText = card.dataset.prompt;
                userInput.value = promptText;
                userInput.focus();
                // If it's a prompt that suggests using an image, we don't send it right away.
                // We let the user choose a file first.
            });
        });
    });
    </script>
</body>
</html>