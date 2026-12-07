'use strict';
const loginReturn = document.getElementById('login-return');
if (loginReturn && /^#[a-zA-Z0-9_-]{1,128}$/.test(window.location.hash)) {
    loginReturn.value = loginReturn.value.split('#')[0] + window.location.hash;
}
