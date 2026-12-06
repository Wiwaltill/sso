const groupsClaim = 'https://github.com/Wiwaltill/sso/claims/portal_groups';
const appGroups = ['stromplaner', 'production-cloud'];

exports.onExecutePostLogin = async (event, api) => {
    const { PORTAL_CLIENT_ID, STROMPLANER_CLIENT_ID, PRODUCTION_CLOUD_CLIENT_ID } = event.secrets;
    const clientId = event.client.client_id;
    const requiredGroup = clientId === STROMPLANER_CLIENT_ID
        ? 'stromplaner'
        : clientId === PRODUCTION_CLOUD_CLIENT_ID ? 'production-cloud' : null;
    if (clientId !== PORTAL_CLIENT_ID && requiredGroup === null) return;

    const access = event.user.app_metadata?.production_apps;
    const groups = appGroups.filter(group => Array.isArray(access) && access.includes(group));
    if (requiredGroup !== null && !groups.includes(requiredGroup)) {
        api.access.deny('Für dieses Konto ist die Anwendung nicht freigeschaltet.');
        return;
    }
    api.idToken.setCustomClaim(groupsClaim, groups);
};
