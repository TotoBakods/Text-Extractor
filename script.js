document.addEventListener('DOMContentLoaded', () => {
    const chatContainer = document.getElementById('chatContainer');
    const welcomeScreen = document.getElementById('welcomeScreen');
    const fileInput = document.getElementById('fileInput');
    const uploadBtn = document.getElementById('uploadBtn');
    const sendBtn = document.getElementById('sendBtn');
    const dropZone = document.getElementById('dropZone'); // This is now the text placeholder
    const inputContainer = document.querySelector('.input-container');
    const uploadPreview = document.getElementById('uploadPreview');
    const previewImg = document.getElementById('previewImg');
    const removePreviewBtn = document.getElementById('removePreview');
    const modelToggle = document.getElementById('modelToggle');

    let currentFile = null;

    // Helper: Scroll to bottom
    function scrollToBottom() {
        chatContainer.scrollTop = chatContainer.scrollHeight;
    }

    // 1. File Handling
    uploadBtn.addEventListener('click', () => fileInput.click());

    fileInput.addEventListener('change', (e) => {
        if (e.target.files.length > 0) {
            handleFileSelection(e.target.files[0]);
        }
    });

    // Drag and Drop on the input bar
    inputContainer.addEventListener('dragover', (e) => {
        e.preventDefault();
        inputContainer.parentElement.classList.add('dragover');
    });
    inputContainer.addEventListener('dragleave', () => {
        inputContainer.parentElement.classList.remove('dragover');
    });
    inputContainer.addEventListener('drop', (e) => {
        e.preventDefault();
        inputContainer.parentElement.classList.remove('dragover');
        if (e.dataTransfer.files.length > 0) {
            handleFileSelection(e.dataTransfer.files[0]);
        }
    });

    function handleFileSelection(file) {
        if (!file.type.startsWith('image/')) {
            alert("Please upload an image.");
            return;
        }
        currentFile = file;

        // Show preview
        const reader = new FileReader();
        reader.onload = (e) => {
            previewImg.src = e.target.result;
            uploadPreview.style.display = 'flex';
            dropZone.textContent = ""; // Clear placeholder
            sendBtn.classList.add('active');
            sendBtn.disabled = false;
        };
        reader.readAsDataURL(file);
    }

    removePreviewBtn.addEventListener('click', () => {
        currentFile = null;
        uploadPreview.style.display = 'none';
        fileInput.value = ''; // Reset input
        dropZone.textContent = "Drag and drop image here or click + to upload";
        sendBtn.classList.remove('active');
        sendBtn.disabled = true;
    });

    // 2. Chat Logic
    sendBtn.addEventListener('click', async () => {
        if (!currentFile) return;

        // Hide welcome screen if first message
        welcomeScreen.style.display = 'none';

        // Add User Message
        addUserMessage(currentFile, previewImg.src);

        // Clear Input
        const fileToUpload = currentFile; // capture reference
        removePreviewBtn.click(); // Reset UI

        // Add Loading AI Message
        const loadingId = addLoadingMessage();
        scrollToBottom();

        // Send Request
        try {
            const version = modelToggle.checked ? 'v2' : 'v1';
            const formData = new FormData();
            formData.append('file', fileToUpload);
            formData.append('version', version);

            const response = await fetch('api.php', {
                method: 'POST',
                body: formData
            });

            // Get raw text first for debugging
            const rawText = await response.text();
            
            let data;
            try {
                data = JSON.parse(rawText);
            } catch (parseError) {
                console.error('JSON Parse Error:', parseError);
                console.error('Raw Response:', rawText);
                removeMessage(loadingId);
                addAiMessage("Error: Invalid server response. Check console for details.");
                return;
            }

            // Remove loading
            removeMessage(loadingId);

            if (response.ok) {
                addAiMessage(data.text || data.error || "No text extracted.");
            } else {
                addAiMessage("Error: " + (data.error || "Failed to extract text."));
            }

        } catch (e) {
            removeMessage(loadingId);
            addAiMessage("Error: Could not connect to server. " + e.message);
            console.error(e);
        }

        scrollToBottom();
    });

    // UI Helpers
    function addUserMessage(file, imgSrc) {
        const div = document.createElement('div');
        div.className = 'message user';
        div.innerHTML = `
            <div class="avatar"><i class="fa-solid fa-user"></i></div>
            <div class="message-content">
                <div class="image-preview-bubble">
                    <img src="${imgSrc}" alt="User Upload">
                </div>
            </div>
        `;
        chatContainer.appendChild(div);
    }

    function addLoadingMessage() {
        const id = 'msg-' + Date.now();
        const div = document.createElement('div');
        div.className = 'message ai';
        div.id = id;
        div.innerHTML = `
            <div class="avatar"><i class="fa-solid fa-robot"></i></div>
            <div class="message-content">
                <div class="typing-indicator">
                    <span></span><span></span><span></span>
                </div>
            </div>
        `;
        chatContainer.appendChild(div);
        return id;
    }

    function removeMessage(id) {
        const el = document.getElementById(id);
        if (el) el.remove();
    }

    // New format function for text content
    function formatText(text) {
        // Escape HTML
        const safeText = text.replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;");

        // Basic Markdown-like formatting helpers (optional)
        // For now, PRE tag styling via CSS is safer or simple replacements:
        return safeText;
    }

    function addAiMessage(text) {
        const div = document.createElement('div');
        div.className = 'message ai';

        // Unique ID for copy button
        const btnId = 'copy-' + Date.now();

        div.innerHTML = `
            <div class="avatar"><i class="fa-solid fa-bolt"></i></div>
            <div class="message-content">
                <div class="text-content">${formatText(text)}</div>
                <div class="message-actions">
                    <button class="action-btn" id="${btnId}" title="Copy">
                        <i class="fa-regular fa-copy"></i>
                    </button>
                </div>
            </div>
        `;
        chatContainer.appendChild(div);

        // Bind copy
        document.getElementById(btnId).addEventListener('click', () => {
            navigator.clipboard.writeText(text);
            const icon = document.querySelector(`#${btnId} i`);
            icon.classList.remove('fa-copy');
            icon.classList.add('fa-check');
            setTimeout(() => {
                icon.classList.remove('fa-check');
                icon.classList.add('fa-copy');
            }, 2000);
        });
    }

});
