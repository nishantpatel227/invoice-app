// Saves InvoLeaf's weekly backup in your Google Drive. InvoLeaf can only add copies here, not read your Drive.
const SECRET = '__SECRET__';
const FOLDER = '__FOLDER__';
const KEEP = __KEEP__;

function doPost(e) {
    try {
        const sent = JSON.parse(e.postData.contents);
        if (sent.secret !== SECRET) return answer({ ok: false, error: 'secret' });

        const folder = backupFolder();
        folder.createFile(Utilities.newBlob(Utilities.base64Decode(sent.data), 'application/zip', sent.name));

        // Older copies go to the bin. Only this script's own files, by name.
        const copies = [];
        const files = folder.getFiles();
        while (files.hasNext()) {
            const file = files.next();
            if (/^involeaf-[\d-]+\.zip$/.test(file.getName())) copies.push(file);
        }
        copies.sort((a, b) => (a.getName() < b.getName() ? 1 : -1));
        copies.slice(KEEP).forEach((file) => file.setTrashed(true));

        return answer({ ok: true, folder: folder.getUrl() });
    } catch (error) {
        return answer({ ok: false, error: String(error) });
    }
}

function backupFolder() {
    const saved = PropertiesService.getScriptProperties();
    const id = saved.getProperty('folder');
    if (id) {
        try {
            const folder = DriveApp.getFolderById(id);
            if (!folder.isTrashed()) return folder;
        } catch (error) {
            // Deleted: make a new one
        }
    }
    const folder = DriveApp.createFolder(FOLDER);
    saved.setProperty('folder', folder.getId());
    return folder;
}

function answer(result) {
    return ContentService.createTextOutput(JSON.stringify(result)).setMimeType(ContentService.MimeType.JSON);
}
