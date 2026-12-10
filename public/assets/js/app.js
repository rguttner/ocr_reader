const formatBytes = (bytes) => `${(bytes / 1024 / 1024).toFixed(2)} MB`;
const maxUploadBytes = 10 * 1024 * 1024;
const allowedTypes = new Set(["image/jpeg", "image/png"]);

const fetchJson = async (url, options) => {
    const response = await fetch(url, options);
    let result;
    try {
        result = await response.json();
    } catch {
        throw new Error("Server vrátil neplatnou JSON odpověď.");
    }

    if (!result || typeof result !== "object" || Array.isArray(result)) {
        throw new Error("Server vrátil neplatnou JSON odpověď.");
    }
    if (!response.ok) {
        throw new Error(typeof result.error === "string" ? result.error : "Požadavek se nepodařilo dokončit.");
    }

    return result;
};

const uploadForm = document.querySelector("#upload-form");
if (uploadForm) {
    const fileInput = document.querySelector("#image-file");
    const dropZone = document.querySelector("#drop-zone");
    const previewWrap = document.querySelector("#preview-wrap");
    const imagePreview = document.querySelector("#image-preview");
    const fileName = document.querySelector("#file-name");
    const fileSize = document.querySelector("#file-size");
    const message = document.querySelector("#upload-message");
    const submitButton = document.querySelector("#submit-upload");
    let selectedFile = null;
    let previewUrl = null;

    const setMessage = (text, isError = false) => {
        message.textContent = text;
        message.classList.toggle("is-error", isError);
    };

    const setFile = (file) => {
        if (!file) return;
        if (!allowedTypes.has(file.type)) {
            setMessage("Vyberte soubor ve formátu JPG nebo PNG.", true);
            return;
        }
        if (file.size > maxUploadBytes) {
            setMessage("Soubor je větší než povolených 10 MB.", true);
            return;
        }
        if (file.size === 0) {
            setMessage("Vybraný soubor je prázdný.", true);
            return;
        }

        if (previewUrl) URL.revokeObjectURL(previewUrl);
        selectedFile = file;
        previewUrl = URL.createObjectURL(file);
        imagePreview.src = previewUrl;
        fileName.textContent = file.name;
        fileSize.textContent = formatBytes(file.size);
        previewWrap.hidden = false;
        dropZone.hidden = true;
        submitButton.disabled = false;
        setMessage("");
    };

    fileInput.addEventListener("change", () => setFile(fileInput.files[0]));
    document.querySelector("#remove-file").addEventListener("click", () => {
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = null;
        selectedFile = null;
        fileInput.value = "";
        imagePreview.removeAttribute("src");
        previewWrap.hidden = true;
        dropZone.hidden = false;
        submitButton.disabled = true;
        setMessage("");
    });

    for (const eventName of ["dragenter", "dragover"]) {
        dropZone.addEventListener(eventName, (event) => {
            event.preventDefault();
            dropZone.classList.add("is-dragging");
        });
    }
    for (const eventName of ["dragleave", "drop"]) {
        dropZone.addEventListener(eventName, (event) => {
            event.preventDefault();
            dropZone.classList.remove("is-dragging");
        });
    }
    dropZone.addEventListener("drop", (event) => setFile(event.dataTransfer.files[0]));

    uploadForm.addEventListener("submit", async (event) => {
        event.preventDefault();
        if (!selectedFile) return;

        const body = new FormData();
        body.append("file", selectedFile);
        submitButton.disabled = true;
        setMessage("Probíhá rozpoznávání textu. Může to chvíli trvat…");

        try {
            const result = await fetchJson("/api/ocr", { method: "POST", body });
            window.location.assign(`/analyses/${result.id}`);
        } catch (error) {
            setMessage(error.message || "Nepodařilo se spojit se serverem.", true);
            submitButton.disabled = false;
        }
    });
}

for (const button of document.querySelectorAll(".delete-analysis")) {
    button.addEventListener("click", async () => {
        const id = button.dataset.analysisId;
        if (!window.confirm("Opravdu chcete tuto analýzu a její obrázek smazat?")) return;

        const message = document.querySelector("#history-message");
        button.disabled = true;
        try {
            const result = await fetchJson(`/api/analyses/${id}`, { method: "DELETE" });
            if (result.deleted !== true) throw new Error("Analýzu se nepodařilo smazat.");
            document.querySelector(`#analysis-row-${CSS.escape(id)}`)?.remove();
            message.textContent = "Analýza byla smazána.";
            message.classList.remove("is-error");
        } catch (error) {
            button.disabled = false;
            message.textContent = error.message || "Nepodařilo se spojit se serverem.";
            message.classList.add("is-error");
        }
    });
}

const recognizedText = document.querySelector("#recognized-text");
const detailMessage = document.querySelector("#detail-message");
const copyButton = document.querySelector("#copy-text");
if (recognizedText && copyButton) {
    copyButton.addEventListener("click", async () => {
        try {
            await navigator.clipboard.writeText(recognizedText.value);
            detailMessage.textContent = "Text byl zkopírován do schránky.";
            detailMessage.classList.remove("is-error");
        } catch {
            recognizedText.focus();
            recognizedText.select();
            detailMessage.textContent = "Kopírování se nezdařilo. Text můžete označit a zkopírovat ručně.";
            detailMessage.classList.add("is-error");
        }
    });
}

const downloadButton = document.querySelector("#download-text");
if (recognizedText && downloadButton) {
    downloadButton.addEventListener("click", () => {
        const blob = new Blob([recognizedText.value], { type: "text/plain;charset=utf-8" });
        const url = URL.createObjectURL(blob);
        const link = document.createElement("a");
        link.href = url;
        link.download = "rozpoznany-text.txt";
        link.click();
        URL.revokeObjectURL(url);
    });
}
