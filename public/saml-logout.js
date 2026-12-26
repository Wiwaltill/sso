document.addEventListener('DOMContentLoaded', () => {
    const form=document.querySelector('[data-slo-post][data-slo-auto="1"]');
    const link=document.querySelector('a[data-slo-target][data-slo-auto="1"]');
    if(form)setTimeout(()=>form.submit(),150);
    else if(link)setTimeout(()=>location.assign(link.href),150);
});
