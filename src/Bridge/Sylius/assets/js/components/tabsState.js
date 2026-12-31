const STORAGE_KEY = 'joli-media-tabs-active';

/**
 * The tabs of the shadcn theme are driven by the "admin--tabs" Stimulus controller,
 * which selects the tab named in the URL hash, or the one flagged as active.
 */
const configureStimulusTabsState = (tabContainer) => {
    const tabs = [...tabContainer.querySelectorAll('[role="tab"]')];

    const storeTab = (tab) => localStorage.setItem(STORAGE_KEY, tab.getAttribute('aria-controls'));

    tabs.forEach((tab) => {
        tab.addEventListener('click', () => storeTab(tab));
    });

    // the controller prevents the default action of the keys selecting another tab, and focuses this tab
    tabContainer.addEventListener('keydown', (event) => {
        if (event.defaultPrevented && tabs.includes(document.activeElement)) {
            storeTab(document.activeElement);
        }
    });

    const storedTab = tabs.find((tab) => tab.getAttribute('aria-controls') === localStorage.getItem(STORAGE_KEY));
    if (!storedTab || window.location.hash.startsWith('#tab-')) {
        return;
    }

    tabs.forEach((tab) => {
        tab.dataset.active = tab === storedTab ? 'true' : 'false';
    });

    // the controller is already connected
    if (storedTab.dataset.state) {
        storedTab.click();
    }
};

const configureTabsState = () => {
    const stimulusTabContainer = document.querySelector('[data-component="tabs"]');
    if (stimulusTabContainer) {
        configureStimulusTabsState(stimulusTabContainer);

        return;
    }

    const tabContainer = document.querySelector('[data-bs-toggle="tabs"]');
    if (!tabContainer) {
        return;
    }

    const restoreTab = () => {
        const storedTab = localStorage.getItem(STORAGE_KEY);
        if (!storedTab) {
            return;
        }

        const tab = tabContainer.querySelector(`[href="#${storedTab}"]`);
        if (tab) {
            const bsTab = new bootstrap.Tab(tab);
            bsTab.show();
        }
    };

    tabContainer.addEventListener('shown.bs.tab', (e) => {
        const target = e.target.getAttribute('href');
        if (target) {
            localStorage.setItem(STORAGE_KEY, target.replace('#', ''));
        }
    });

    restoreTab();
};

export default configureTabsState;
