// Initialize Lucide icons
lucide.createIcons();

// State management
let uploadedFiles = []; // Array of { name: string, data: Uint8Array, pdfDoc: PDFLib.PDFDocument, pdfjsDoc: any }
let pagesState = []; // Array of { fileIndex: number, pageIndex: number, id: string, rotation: number, thumbUrl: string, fileName: string, masks: [], selected: boolean }

// History management (Undo/Redo)
let history = [];
let historyIndex = -1;
const MAX_HISTORY = 50;

// Modal/Canvas Editor State
let currentEditingPageId = null;
let currentMasks = [];
let isDrawing = false;
let startX, startY;
let tempCanvas, tempCtx;

// For range selection
let lastSelectedIndex = -1;

// Drag-to-select state
let isDraggingMarquee = false;
let marqueeStart = { docX: 0, docY: 0, isAdding: false };
let lastMousePos = { clientX: 0, clientY: 0 };
const selectionBox = document.getElementById('selection-box');

function saveHistory() {
    if (historyIndex < history.length - 1) {
        history = history.slice(0, historyIndex + 1);
    }
    const stateCopy = JSON.parse(JSON.stringify(pagesState));
    history.push(stateCopy);
    if (history.length > MAX_HISTORY) history.shift();
    else historyIndex++;
    updateHistoryButtons();
}

function undo() {
    if (historyIndex > 0) {
        historyIndex--;
        pagesState = JSON.parse(JSON.stringify(history[historyIndex]));
        renderGrid();
        updateUIState();
        updateHistoryButtons();
    }
}

function redo() {
    if (historyIndex < history.length - 1) {
        historyIndex++;
        pagesState = JSON.parse(JSON.stringify(history[historyIndex]));
        renderGrid();
        updateUIState();
        updateHistoryButtons();
    }
}

function updateHistoryButtons() {
    document.getElementById('undo-btn').disabled = historyIndex <= 0;
    document.getElementById('redo-btn').disabled = historyIndex >= history.length - 1;
}

// DOM Elements
const dropZone = document.getElementById('drop-zone');
const fileInput = document.getElementById('file-input');
const selectBtn = document.getElementById('select-btn');
const editorSection = document.getElementById('editor-section');
const uploadSection = document.getElementById('upload-section');
const pageGrid = document.getElementById('page-grid');
const pageCountEl = document.getElementById('page-count');
const selectedCountEl = document.getElementById('selected-count');
const selectionActions = document.getElementById('selection-actions');
const clearBtn = document.getElementById('clear-btn');
const printBtn = document.getElementById('print-btn');
const downloadBtn = document.getElementById('download-btn');
const undoBtn = document.getElementById('undo-btn');
const redoBtn = document.getElementById('redo-btn');
const filenameInput = document.getElementById('filename-input');
const overlay = document.getElementById('overlay');
const overlayText = document.getElementById('overlay-text');

// Selection Actions
const selectAllBtn = document.getElementById('select-all-btn');
const invertBtn = document.getElementById('invert-btn');
const deselectBtn = document.getElementById('deselect-btn');
const deleteSelectedBtn = document.getElementById('delete-selected-btn');

// Modal Elements
const editorModal = document.getElementById('editor-modal');
const editorCanvas = document.getElementById('editor-canvas');
const modalClose = document.getElementById('modal-close');
const modalSave = document.getElementById('modal-save');
const modalClearMasks = document.getElementById('modal-clear-masks');

// PDF.js worker setup
pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';

// --- Event Listeners ---

selectBtn.addEventListener('click', () => fileInput.click());
fileInput.addEventListener('change', (e) => handleFiles(e.target.files));

dropZone.addEventListener('dragover', (e) => {
    e.preventDefault();
    dropZone.classList.add('drag-over');
});
dropZone.addEventListener('dragleave', () => dropZone.classList.remove('drag-over'));
dropZone.addEventListener('drop', (e) => {
    e.preventDefault();
    dropZone.classList.remove('drag-over');
    handleFiles(e.dataTransfer.files);
});

clearBtn.addEventListener('click', () => {
    if (confirm('모든 페이지를 지우시겠습니까?')) {
        pagesState = [];
        saveHistory();
        renderGrid();
        updateUIState();
    }
});

printBtn.addEventListener('click', printPDF);
downloadBtn.addEventListener('click', exportPDF);
undoBtn.addEventListener('click', undo);
redoBtn.addEventListener('click', redo);

// Selection Events
selectAllBtn.addEventListener('click', () => {
    pagesState.forEach(p => p.selected = true);
    renderGrid();
    updateSelectionUI();
});

deselectBtn.addEventListener('click', () => {
    pagesState.forEach(p => p.selected = false);
    renderGrid();
    updateSelectionUI();
});

invertBtn.addEventListener('click', () => {
    pagesState.forEach(p => p.selected = !p.selected);
    renderGrid();
    updateSelectionUI();
});

deleteSelectedBtn.addEventListener('click', () => {
    const selectedCount = pagesState.filter(p => p.selected).length;
    if (selectedCount === 0) return;
    
    if (confirm(`선택한 ${selectedCount}개 페이지를 삭제하시겠습니까?`)) {
        pagesState = pagesState.filter(p => !p.selected);
        saveHistory();
        renderGrid();
        updateUIState();
    }
});

document.addEventListener('keydown', (e) => {
    if (e.ctrlKey || e.metaKey) {
        if (e.key === 'z') {
            if (e.shiftKey) redo();
            else undo();
        } else if (e.key === 'y') {
            redo();
        } else if (e.key === 'a') {
            e.preventDefault();
            pagesState.forEach(p => p.selected = true);
            renderGrid();
            updateSelectionUI();
        } else if (e.key === 'i') {
            e.preventDefault();
            pagesState.forEach(p => p.selected = !p.selected);
            renderGrid();
            updateSelectionUI();
        }
    } else if (e.key === 'Delete' || e.key === 'Backspace') {
        if (document.activeElement.tagName !== 'INPUT') {
            const selected = pagesState.filter(p => p.selected);
            if (selected.length > 0) deleteSelectedBtn.click();
        }
    }
});

// Marquee Selection Logic
document.querySelector('.page-grid-container').addEventListener('mousedown', (e) => {
    if (e.target.closest('.page-item') || e.target.closest('button')) return;
    
    isDraggingMarquee = true;
    marqueeStart = { 
        docX: e.pageX, 
        docY: e.pageY,
        isAdding: e.ctrlKey || e.shiftKey
    };
    lastMousePos = { clientX: e.clientX, clientY: e.clientY };
    
    selectionBox.style.display = 'block';
    selectionBox.style.left = `${e.clientX}px`;
    selectionBox.style.top = `${e.clientY}px`;
    selectionBox.style.width = '0px';
    selectionBox.style.height = '0px';

    if (!marqueeStart.isAdding) {
        pagesState.forEach(p => p.selected = false);
        renderGrid();
    }
    
    requestAnimationFrame(marqueeLoop);
});

window.addEventListener('mousemove', (e) => {
    if (!isDraggingMarquee) return;
    lastMousePos = { clientX: e.clientX, clientY: e.clientY };
});

function marqueeLoop() {
    if (!isDraggingMarquee) return;

    // 1. Auto-scroll logic
    const threshold = 80; // pixels from edge
    const maxSpeed = 15;
    const viewHeight = window.innerHeight;
    let dy = 0;

    if (lastMousePos.clientY < threshold) {
        dy = -maxSpeed * (1 - Math.max(0, lastMousePos.clientY) / threshold);
    } else if (lastMousePos.clientY > viewHeight - threshold) {
        dy = maxSpeed * (1 - Math.max(0, viewHeight - lastMousePos.clientY) / threshold);
    }

    if (dy !== 0) {
        window.scrollBy(0, dy);
    }

    // 2. Update selection box (Viewport relative since it's position:fixed)
    const scrollX = window.scrollX;
    const scrollY = window.scrollY;

    const startViewportX = marqueeStart.docX - scrollX;
    const startViewportY = marqueeStart.docY - scrollY;
    
    const left = Math.min(startViewportX, lastMousePos.clientX);
    const top = Math.min(startViewportY, lastMousePos.clientY);
    const width = Math.abs(lastMousePos.clientX - startViewportX);
    const height = Math.abs(lastMousePos.clientY - startViewportY);

    selectionBox.style.left = `${left}px`;
    selectionBox.style.top = `${top}px`;
    selectionBox.style.width = `${width}px`;
    selectionBox.style.height = `${height}px`;

    const marqueeRect = { left, top, right: left + width, bottom: top + height };
    
    // 3. Update items selection
    const items = document.querySelectorAll('.page-item');
    items.forEach(item => {
        const itemRect = item.getBoundingClientRect();
        const id = item.dataset.id;
        const page = pagesState.find(p => p.id === id);
        
        const isIntersecting = !(itemRect.left > marqueeRect.right || 
                                 itemRect.right < marqueeRect.left || 
                                 itemRect.top > marqueeRect.bottom || 
                                 itemRect.bottom < marqueeRect.top);
        
        if (isIntersecting) {
            page.selected = true;
            item.classList.add('selected');
        } else if (!marqueeStart.isAdding) {
            // Only deselect if we are not in "add mode" (Ctrl/Shift)
            page.selected = false;
            item.classList.remove('selected');
        }
    });
    
    updateSelectionUI();
    requestAnimationFrame(marqueeLoop);
}

window.addEventListener('mouseup', () => {
    if (isDraggingMarquee) {
        isDraggingMarquee = false;
        selectionBox.style.display = 'none';
        renderGrid();
    }
});

// Modal Events
modalClose.addEventListener('click', () => editorModal.classList.add('hidden'));
modalClearMasks.addEventListener('click', () => {
    currentMasks = [];
    drawCanvas();
});
modalSave.addEventListener('click', async () => {
    const page = pagesState.find(p => p.id === currentEditingPageId);
    if (page) {
        page.masks = [...currentMasks];
        showOverlay('섬네일 업데이트 중...');
        try {
            const sourceFile = uploadedFiles[page.fileIndex];
            if (sourceFile.type === 'pdf') {
                const pdfPage = await sourceFile.pdfjsDoc.getPage(page.pageIndex + 1);
                page.thumbUrl = await generateThumbnail(pdfPage, page.masks);
            } else {
                const img = await loadImage(sourceFile.data, sourceFile.mimeType);
                const canvas = document.createElement('canvas');
                const ctx = canvas.getContext('2d');
                const MAX_WIDTH = 200;
                const scale = MAX_WIDTH / img.width;
                canvas.width = MAX_WIDTH;
                canvas.height = img.height * scale;
                ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
                
                if (page.masks.length > 0) {
                    ctx.fillStyle = 'black';
                    const maskRatio = canvas.width / (img.width * 1.5); // openMaskEditor scale is 1.5 but adjusted for image
                    // Wait, let's sync the logic for mask scaling.
                    const editorScale = 1.0; // We'll keep it simple for images.
                    // Actually, let's look at openMaskEditor below.
                    // If editorCanvas.width = img.width * (1.5 / 2); then ratio is...
                }
                // Simplified thumb update for image masks (re-generating properly)
                page.thumbUrl = await generateImageThumbnailWithMasks(img, page.masks);
            }
        } catch (err) {
            console.error(err);
        }
        hideOverlay();
        saveHistory();
        renderGrid();
    }
    editorModal.classList.add('hidden');
});

async function generateImageThumbnailWithMasks(img, masks) {
    const canvas = document.createElement('canvas');
    const ctx = canvas.getContext('2d');
    const MAX_WIDTH = 200;
    const scale = MAX_WIDTH / img.width;
    canvas.width = MAX_WIDTH;
    canvas.height = img.height * scale;
    ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
    
    if (masks && masks.length > 0) {
        ctx.fillStyle = 'black';
        // Match the coordinate system of openMaskEditor
        // In openMaskEditor for images: 
        // editorCanvas.width = img.width * 0.75; // if we use 1.5/2
        const editorDrawScale = 0.75; 
        const ratio = scale / editorDrawScale;
        masks.forEach(mask => {
            ctx.fillRect(mask.x * ratio, mask.y * ratio, mask.w * ratio, mask.h * ratio);
        });
    }
    return canvas.toDataURL('image/jpeg', 0.85);
}

// Canvas Events
editorCanvas.addEventListener('mousedown', startDrawing);
editorCanvas.addEventListener('mousemove', draw);
editorCanvas.addEventListener('mouseup', stopDrawing);
editorCanvas.addEventListener('mouseleave', stopDrawing);

function startDrawing(e) {
    isDrawing = true;
    const rect = editorCanvas.getBoundingClientRect();
    const scaleX = editorCanvas.width / rect.width;
    const scaleY = editorCanvas.height / rect.height;
    startX = (e.clientX - rect.left) * scaleX;
    startY = (e.clientY - rect.top) * scaleY;
}

function draw(e) {
    if (!isDrawing) return;
    const rect = editorCanvas.getBoundingClientRect();
    const scaleX = editorCanvas.width / rect.width;
    const scaleY = editorCanvas.height / rect.height;
    const currentX = (e.clientX - rect.left) * scaleX;
    const currentY = (e.clientY - rect.top) * scaleY;
    drawCanvas();
    const ctx = editorCanvas.getContext('2d');
    ctx.fillStyle = 'rgba(0, 0, 0, 0.5)';
    ctx.fillRect(startX, startY, currentX - startX, currentY - startY);
}

function stopDrawing(e) {
    if (!isDrawing) return;
    isDrawing = false;
    const rect = editorCanvas.getBoundingClientRect();
    const scaleX = editorCanvas.width / rect.width;
    const scaleY = editorCanvas.height / rect.height;
    const endX = (e.clientX - rect.left) * scaleX;
    const endY = (e.clientY - rect.top) * scaleY;
    const x = Math.min(startX, endX);
    const y = Math.min(startY, endY);
    const w = Math.abs(endX - startX);
    const h = Math.abs(endY - startY);
    if (w > 5 && h > 5) {
        currentMasks.push({ x, y, w, h });
    }
    drawCanvas();
}

// Initialize Sortable
const sortable = new Sortable(pageGrid, {
    animation: 250,
    ghostClass: 'sortable-ghost',
    draggable: '.page-item',
    filter: '.delete-btn, .rotate-btn, .mask-btn',
    onEnd: (evt) => {
        const draggedId = evt.item.dataset.id;
        const draggedPage = pagesState.find(p => p.id === draggedId);
        
        if (draggedPage && draggedPage.selected) {
            // If dragging a selected item, move ALL selected items as a block
            const selectedPages = pagesState.filter(p => p.selected);
            const nonSelectedPages = pagesState.filter(p => !p.selected);
            
            // Find where the dragged item landed relative to non-selected items
            const currentItemEls = Array.from(pageGrid.querySelectorAll('.page-item'));
            const landingIndex = currentItemEls.indexOf(evt.item);
            
            let nonSelectedBefore = 0;
            for (let i = 0; i < landingIndex; i++) {
                if (!currentItemEls[i].classList.contains('selected')) {
                    nonSelectedBefore++;
                }
            }
            
            // Reconstruct pagesState by inserting selected block into non-selected list
            const newState = [...nonSelectedPages];
            newState.splice(nonSelectedBefore, 0, ...selectedPages);
            pagesState = newState;
        } else {
            // Normal single item move
            const itemEls = Array.from(pageGrid.querySelectorAll('.page-item'));
            const newOrder = itemEls.map(item => item.dataset.id);
            pagesState = newOrder.map(id => pagesState.find(p => p.id === id));
        }
        
        saveHistory();
        renderGrid();
    }
});

// --- Core Functions ---

async function handleFiles(files) {
    if (files.length === 0) return;
    showOverlay('파일을 분석하는 중...');
    for (const file of files) {
        const isPdf = file.type === 'application/pdf';
        const isImage = file.type.startsWith('image/');

        if (!isPdf && !isImage) continue;

        try {
            const dataBuffer = await file.arrayBuffer();
            const dataArray = new Uint8Array(dataBuffer);
            const fileIndex = uploadedFiles.length;

            if (isPdf) {
                const pdfDoc = await PDFLib.PDFDocument.load(dataArray);
                const pdfjsDoc = await pdfjsLib.getDocument({ data: dataArray }).promise;
                uploadedFiles.push({ type: 'pdf', name: file.name, data: dataArray, pdfDoc, pdfjsDoc });
                for (let i = 1; i <= pdfjsDoc.numPages; i++) {
                    const page = await pdfjsDoc.getPage(i);
                    const id = Math.random().toString(36).substr(2, 9);
                    const thumbUrl = await generateThumbnail(page, []);
                    pagesState.push({
                        id, fileIndex, pageIndex: i - 1, fileName: file.name,
                        thumbUrl, rotation: 0, masks: [], selected: false
                    });
                }
            } else {
                // It's an image
                const id = Math.random().toString(36).substr(2, 9);
                const thumbUrl = await generateImageThumbnail(file);
                uploadedFiles.push({ type: 'image', name: file.name, data: dataArray, mimeType: file.type });
                pagesState.push({
                    id, fileIndex, pageIndex: 0, fileName: file.name,
                    thumbUrl, rotation: 0, masks: [], selected: false
                });
            }
        } catch (err) {
            console.error(err);
            alert(`${file.name} 읽기 오류: ${err.message}`);
        }
    }
    saveHistory();
    renderGrid();
    updateUIState();
    hideOverlay();
}

async function loadImage(data, mimeType) {
    return new Promise((resolve, reject) => {
        const blob = new Blob([data], { type: mimeType });
        const url = URL.createObjectURL(blob);
        const img = new Image();
        img.onload = () => {
            URL.revokeObjectURL(url);
            resolve(img);
        };
        img.onerror = (err) => {
            URL.revokeObjectURL(url);
            reject(err);
        };
        img.src = url;
    });
}

async function generateImageThumbnail(file) {
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = (e) => {
            const img = new Image();
            img.onload = () => {
                const canvas = document.createElement('canvas');
                const ctx = canvas.getContext('2d');
                const MAX_WIDTH = 200;
                const scale = MAX_WIDTH / img.width;
                canvas.width = MAX_WIDTH;
                canvas.height = img.height * scale;
                ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
                resolve(canvas.toDataURL('image/jpeg', 0.85));
            };
            img.onerror = reject;
            img.src = e.target.result;
        };
        reader.onerror = reject;
        reader.readAsDataURL(file);
    });
}

async function generateThumbnail(page, masks = []) {
    const viewport = page.getViewport({ scale: 0.6 });
    const canvas = document.createElement('canvas');
    const context = canvas.getContext('2d');
    canvas.height = viewport.height;
    canvas.width = viewport.width;
    await page.render({ canvasContext: context, viewport: viewport }).promise;
    if (masks && masks.length > 0) {
        context.fillStyle = 'black';
        const ratio = 0.6 / 1.5;
        masks.forEach(mask => {
            context.fillRect(mask.x * ratio, mask.y * ratio, mask.w * ratio, mask.h * ratio);
        });
    }
    return canvas.toDataURL('image/jpeg', 0.85);
}

function renderGrid() {
    pageGrid.innerHTML = '';
    pagesState.forEach((pageData, index) => {
        const item = document.createElement('div');
        item.className = `page-item ${pageData.selected ? 'selected' : ''}`;
        item.dataset.id = pageData.id;
        item.dataset.index = index;
        
        item.innerHTML = `
            <button class="delete-btn" title="삭제" onclick="event.stopPropagation(); deletePage('${pageData.id}')"><i data-lucide="x"></i></button>
            <button class="rotate-btn" title="회전" onclick="event.stopPropagation(); rotatePage('${pageData.id}')"><i data-lucide="rotate-cw"></i></button>
            <button class="mask-btn" title="마스킹" onclick="event.stopPropagation(); openMaskEditor('${pageData.id}')"><i data-lucide="shield-alert"></i></button>
            <div class="thumbnail-container" style="transform: rotate(${pageData.rotation}deg)">
                <img src="${pageData.thumbUrl}" style="width: 100%; height: auto; display: block;">
                ${pageData.masks.length > 0 ? '<div class="mask-indicator" title="마스킹 적용됨">MASKED</div>' : ''}
            </div>
            <div class="page-info">
                <span class="page-number">#${index + 1}</span>
                <span class="file-name" title="${pageData.fileName}">${pageData.fileName}</span>
            </div>
        `;
        
        item.addEventListener('click', (e) => handlePageClick(e, pageData.id));
        pageGrid.appendChild(item);
    });
    lucide.createIcons();
    updatePageNumbers();
    updateSelectionUI();
}

function handlePageClick(e, id) {
    const index = pagesState.findIndex(p => p.id === id);
    if (index === -1) return;

    if (e.shiftKey && lastSelectedIndex !== -1) {
        const start = Math.min(lastSelectedIndex, index);
        const end = Math.max(lastSelectedIndex, index);
        const newState = !pagesState[index].selected;
        for (let i = start; i <= end; i++) {
            pagesState[i].selected = newState;
        }
    } else {
        pagesState[index].selected = !pagesState[index].selected;
        lastSelectedIndex = index;
    }
    renderGrid();
}

function updateSelectionUI() {
    const selectedCount = pagesState.filter(p => p.selected).length;
    if (selectedCount > 0) {
        selectedCountEl.classList.remove('hidden');
        selectedCountEl.querySelector('.count-num').textContent = selectedCount;
        selectionActions.classList.remove('hidden');
    } else {
        selectedCountEl.classList.add('hidden');
        selectionActions.classList.add('hidden');
        lastSelectedIndex = -1;
    }
}

window.deletePage = function(id) {
    pagesState = pagesState.filter(p => p.id !== id);
    saveHistory();
    renderGrid();
    updateUIState();
};

window.rotatePage = function(id) {
    const page = pagesState.find(p => p.id === id);
    if (page) {
        page.rotation = (page.rotation + 90) % 360;
        saveHistory();
        renderGrid();
    }
};

window.openMaskEditor = async function(id) {
    currentEditingPageId = id;
    const pageData = pagesState.find(p => p.id === id);
    if (!pageData) return;
    currentMasks = [...pageData.masks];
    showOverlay('편집기를 여는 중...');
    try {
        const sourceFile = uploadedFiles[pageData.fileIndex];
        const ctx = editorCanvas.getContext('2d');
        
        if (sourceFile.type === 'pdf') {
            const pdf = sourceFile.pdfjsDoc;
            const page = await pdf.getPage(pageData.pageIndex + 1);
            const viewport = page.getViewport({ scale: 1.5 });
            editorCanvas.width = viewport.width;
            editorCanvas.height = viewport.height;
            await page.render({ canvasContext: ctx, viewport: viewport }).promise;
        } else {
            const img = await loadImage(sourceFile.data, sourceFile.mimeType);
            // Use same scale for images for UX consistency
            const baseScale = 0.75; // To make it fit similarly to PDF scale 1.5
            editorCanvas.width = img.width * baseScale;
            editorCanvas.height = img.height * baseScale;
            ctx.drawImage(img, 0, 0, editorCanvas.width, editorCanvas.height);
        }
        
        const bgData = ctx.getImageData(0, 0, editorCanvas.width, editorCanvas.height);
        tempCanvas = document.createElement('canvas');
        tempCanvas.width = editorCanvas.width;
        tempCanvas.height = editorCanvas.height;
        tempCtx = tempCanvas.getContext('2d');
        tempCtx.putImageData(bgData, 0, 0);
        drawCanvas();
        editorModal.classList.remove('hidden');
    } catch (err) {
        console.error(err);
        alert('편집기를 열 수 없습니다: ' + err.message);
    } finally {
        hideOverlay();
    }
};

function drawCanvas() {
    const ctx = editorCanvas.getContext('2d');
    ctx.drawImage(tempCanvas, 0, 0);
    ctx.fillStyle = 'black';
    currentMasks.forEach(mask => {
        ctx.fillRect(mask.x, mask.y, mask.w, mask.h);
    });
}

function updatePageNumbers() {
    pageCountEl.textContent = pagesState.length;
    const itemEls = pageGrid.querySelectorAll('.page-item');
    itemEls.forEach((el, i) => {
        const numEl = el.querySelector('.page-number');
        if (numEl) numEl.textContent = `#${i + 1}`;
    });
}

function updateUIState() {
    editorSection.classList.toggle('hidden', pagesState.length === 0);
}

async function exportPDF() {
    const pdfBytes = await generateModifiedPDF();
    if (!pdfBytes) return;

    const filenameInput = document.getElementById('filename-input');
    let filename = filenameInput.value.trim() || 'modified_document';
    if (!filename.toLowerCase().endsWith('.pdf')) filename += '.pdf';

    const blob = new Blob([pdfBytes], { type: 'application/pdf' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    link.click();
    setTimeout(() => URL.revokeObjectURL(url), 100);
}

async function printPDF() {
    const pdfBytes = await generateModifiedPDF('인쇄 준비 중...');
    if (!pdfBytes) return;

    const blob = new Blob([pdfBytes], { type: 'application/pdf' });
    const url = URL.createObjectURL(blob);
    
    // Create a hidden iframe for printing
    const iframe = document.createElement('iframe');
    iframe.style.position = 'fixed';
    iframe.style.right = '0';
    iframe.style.bottom = '0';
    iframe.style.width = '0';
    iframe.style.height = '0';
    iframe.style.border = '0';
    iframe.src = url;
    
    document.body.appendChild(iframe);
    
    iframe.onload = function() {
        setTimeout(() => {
            iframe.contentWindow.focus();
            iframe.contentWindow.print();
            setTimeout(() => {
                document.body.removeChild(iframe);
                URL.revokeObjectURL(url);
            }, 1000);
        }, 500);
    };
}

async function generateModifiedPDF(customOverlayText = null) {
    if (pagesState.length === 0) return null;
    
    const saveMode = document.querySelector('input[name="save-mode"]:checked').value;
    const defaultText = saveMode === 'image' ? '이미지로 변환 중... (시간이 걸릴 수 있습니다)' : '새로운 PDF를 생성하는 중...';
    showOverlay(customOverlayText || defaultText);
    
    try {
        const resultPdf = await PDFLib.PDFDocument.create();
        for (const pageInfo of pagesState) {
            const sourceFile = uploadedFiles[pageInfo.fileIndex];
            
            if (sourceFile.type === 'image') {
                const img = await loadImage(sourceFile.data, sourceFile.mimeType);
                const canvas = document.createElement('canvas');
                const viewportRotation = pageInfo.rotation;
                
                if (viewportRotation % 180 === 0) {
                    canvas.width = img.width;
                    canvas.height = img.height;
                } else {
                    canvas.width = img.height;
                    canvas.height = img.width;
                }
                
                const ctx = canvas.getContext('2d');
                
                // 1. First prepare the image with masks (if any) in original orientation
                let processedSource = img;
                if (pageInfo.masks.length > 0) {
                    const maskCanvas = document.createElement('canvas');
                    maskCanvas.width = img.width;
                    maskCanvas.height = img.height;
                    const mCtx = maskCanvas.getContext('2d');
                    mCtx.drawImage(img, 0, 0);
                    mCtx.fillStyle = 'black';
                    const editorBaseScale = 0.75;
                    pageInfo.masks.forEach(mask => {
                        mCtx.fillRect(mask.x / editorBaseScale, mask.y / editorBaseScale, mask.w / editorBaseScale, mask.h / editorBaseScale);
                    });
                    processedSource = maskCanvas;
                }
                
                // 2. Now draw onto the main (possibly rotated) canvas
                ctx.translate(canvas.width / 2, canvas.height / 2);
                ctx.rotate((viewportRotation * Math.PI) / 180);
                ctx.drawImage(processedSource, -img.width / 2, -img.height / 2);
                
                const imgData = canvas.toDataURL('image/jpeg', 0.95);
                const embeddedImg = await resultPdf.embedJpg(imgData);
                const newPage = resultPdf.addPage([embeddedImg.width * 0.72, embeddedImg.height * 0.72]);
                newPage.drawImage(embeddedImg, {
                    x: 0, y: 0, width: newPage.getWidth(), height: newPage.getHeight()
                });
                continue;
            }

            // PDF processing
            if (saveMode === 'image') {
                const pdf = sourceFile.pdfjsDoc;
                const page = await pdf.getPage(pageInfo.pageIndex + 1);
                const viewport = page.getViewport({ scale: 2.5, rotation: pageInfo.rotation });
                const canvas = document.createElement('canvas');
                canvas.width = viewport.width;
                canvas.height = viewport.height;
                const ctx = canvas.getContext('2d');
                await page.render({ canvasContext: ctx, viewport: viewport }).promise;
                if (pageInfo.masks.length > 0) {
                    ctx.fillStyle = 'black';
                    const exportScale = 2.5;
                    const editScale = 1.5;
                    const ratio = exportScale / editScale;
                    pageInfo.masks.forEach(mask => {
                        ctx.fillRect(mask.x * ratio, mask.y * ratio, mask.w * ratio, mask.h * ratio);
                    });
                }
                const imgData = canvas.toDataURL('image/jpeg', 0.9);
                const embeddedImg = await resultPdf.embedJpg(imgData);
                const newPage = resultPdf.addPage([embeddedImg.width * 0.72, embeddedImg.height * 0.72]);
                newPage.drawImage(embeddedImg, {
                    x: 0, y: 0, width: newPage.getWidth(), height: newPage.getHeight()
                });
            } else {
                const [copiedPage] = await resultPdf.copyPages(sourceFile.pdfDoc, [pageInfo.pageIndex]);
                const currentRotation = copiedPage.getRotation().angle;
                copiedPage.setRotation(PDFLib.degrees(currentRotation + pageInfo.rotation));
                if (pageInfo.masks.length > 0) {
                    const { width, height } = copiedPage.getSize();
                    const scale = 1.5;
                    pageInfo.masks.forEach(mask => {
                        const pdfX = (mask.x / scale);
                        const pdfY = height - ((mask.y + mask.h) / scale);
                        const pdfW = mask.w / scale;
                        const pdfH = mask.h / scale;
                        copiedPage.drawRectangle({
                            x: pdfX, y: pdfY, width: pdfW, height: pdfH,
                            color: PDFLib.rgb(0, 0, 0),
                        });
                    });
                }
                resultPdf.addPage(copiedPage);
            }
        }
        return await resultPdf.save();
    } catch (err) {
        console.error(err);
        alert('PDF 생성 중 오류: ' + (err.message || '알 수 없는 오류'));
        return null;
    } finally {
        hideOverlay();
    }
}

function showOverlay(text) {
    overlayText.textContent = text;
    overlay.classList.remove('hidden');
}

function hideOverlay() {
    overlay.classList.add('hidden');
}

saveHistory();
