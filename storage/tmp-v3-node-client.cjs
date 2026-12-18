/**
 * Quick check: does the simulator's SNMPv3 agent verify auth digests?
 * Tries GET with correct and wrong credentials from a Node net-snmp client.
 */
const snmp = require('c:/xampp/htdocs/snmp-laravel/snmp-simulator/node_modules/net-snmp');

function tryGet(label, userName, authPass, privPass) {
    return new Promise((resolve) => {
        const session = snmp.createV3Session('127.0.0.1', {
            name: userName,
            level: snmp.SecurityLevel.authPriv,
            authProtocol: snmp.AuthProtocols.sha,
            authKey: authPass,
            privProtocol: snmp.PrivProtocols.aes,
            privKey: privPass,
        }, { port: 10361, timeout: 2000, retries: 0 });
        session.get(['1.3.6.1.2.1.1.5.0'], (error, varbinds) => {
            if (error) {
                console.log(`${label}: FAIL -> ${error.message}`);
            } else {
                console.log(`${label}: OK -> ${varbinds[0].value.toString()}`);
            }
            session.close();
            resolve();
        });
    });
}

(async () => {
    await tryGet('correct password', 'simuser', 'authpass123', 'privpass123');
    await tryGet('wrong auth pass ', 'simuser', 'WRONGPASS', 'privpass123');
    await tryGet('wrong priv pass ', 'simuser', 'authpass123', 'WRONGPASS');
    await tryGet('wrong username  ', 'nouser', 'authpass123', 'privpass123');
})();
