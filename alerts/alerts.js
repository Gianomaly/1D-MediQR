document.addEventListener("DOMContentLoaded", () => {
    const tabs = document.querySelectorAll(".tab-btn");
    const cards = document.querySelectorAll(".alert-card");
    const emptyFilter = document.querySelector(".empty-filter");

    tabs.forEach((tab) => {
        tab.addEventListener("click", () => {
            tabs.forEach((item) => item.classList.remove("active"));
            tab.classList.add("active");

            const filter = tab.dataset.filter;
            let visibleCount = 0;

            cards.forEach((card) => {
                const category = card.dataset.category;
                const unread = card.dataset.unread === "1";
                const show =
                    filter === "All" ||
                    (filter === "Unread" && unread) ||
                    (filter === "System" && category === "System") ||
                    (filter === "Patient" && category === "Patient");

                card.hidden = !show;
                if (show) visibleCount++;
            });

            if (emptyFilter) emptyFilter.hidden = visibleCount !== 0;
        });
    });
});
