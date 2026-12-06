const servicesMenu = document.getElementById('services-menu');
const servicesToggle = servicesMenu.querySelector('summary');

document.addEventListener('click', event => {
    if (!servicesMenu.contains(event.target)) servicesMenu.open = false;
});

servicesMenu.addEventListener('focusout', event => {
    if (event.relatedTarget && !servicesMenu.contains(event.relatedTarget)) servicesMenu.open = false;
});

servicesMenu.addEventListener('keydown', event => {
    if (event.key === 'Escape' && servicesMenu.open) {
        servicesMenu.open = false;
        servicesToggle.focus();
    }
});

servicesMenu.querySelector('.dropdown-menu').addEventListener('click', event => {
    if (event.target.closest('a')) {
        servicesMenu.open = false;
        servicesToggle.focus();
    }
});
