document.addEventListener('DOMContentLoaded', () => {
    const searchInput = document.getElementById('patientSearch');
    const filterButtons = Array.from(document.querySelectorAll('.filter-chips .chip'));
    const patientCards = Array.from(document.querySelectorAll('.patients-list .patient-card'));
    const noResults = document.getElementById('noSearchResults');
    let activeStatus = 'All';

    function applyFilters() {
        const query = (searchInput?.value || '').trim().toLowerCase();
        let visibleCount = 0;

        patientCards.forEach(card => {
            const matchesStatus = activeStatus === 'All' || card.dataset.status === activeStatus;
            const matchesSearch = (card.dataset.search || '').includes(query);
            const visible = matchesStatus && matchesSearch;
            card.hidden = !visible;
            if (visible) visibleCount++;
        });

        if (noResults) {
            noResults.hidden = visibleCount !== 0;
        }
    }

    filterButtons.forEach(button => {
        button.addEventListener('click', () => {
            activeStatus = button.dataset.status || 'All';
            filterButtons.forEach(item => item.classList.toggle('active', item === button));
            applyFilters();
        });
    });

    searchInput?.addEventListener('input', applyFilters);
});
