const maxTabs = 3;
const openTabs = new Set();

module.exports.default = async ({ page }) => {
    if (page.isClosed()) {
        return;
    }

    if (openTabs.size >= maxTabs) {
        await page.close().catch((error) => {
            if (!page.isClosed()) {
                throw error;
            }
        });
        return;
    }

    openTabs.add(page);
    page.once('close', () => openTabs.delete(page));
};
