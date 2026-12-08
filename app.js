
function showPage(pageId) {
    const pages = document.querySelectorAll("main section");

    pages.forEach(page => {
        page.classList.add("hidden");
    });

    const selectedPage = document.getElementById(pageId);

    if (selectedPage) {
        selectedPage.classList.remove("hidden");
    }
}

document.addEventListener("DOMContentLoaded", function() {
    showPage("patient");
});
