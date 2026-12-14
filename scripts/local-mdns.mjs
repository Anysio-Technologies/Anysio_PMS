import ciao from '@homebridge/ciao';

// This is a development helper, independent of the website and its frontend bundle.
const interfaceName = process.env.ANYSIO_MDNS_INTERFACE || 'Wi-Fi';
const responder = ciao.getResponder({ interface: interfaceName, disableIpv6: true, advertiseIpv6: false });
const service = responder.createService({
    name: 'Anysio local development', hostname: 'anysio-pms', type: 'https', port: 443,
    disabledIpv6: true, txt: { path: '/login' },
});
let stopping = false;

async function stop(code = 0) {
    if (stopping) return;
    stopping = true;
    process.exitCode = code;
    await responder.shutdown();
}

service.on('hostname-change', () => {
    console.error('Another device is using anysio-pms.local. Discovery stopped to avoid an incorrect certificate or passkey hostname.');
    void stop(1);
});
process.on('SIGINT', () => { void stop(); });
process.on('SIGTERM', () => { void stop(); });

try {
    await service.advertise();
    if (service.getHostname().toLowerCase() !== 'anysio-pms.local.') {
        throw new Error('The advertised hostname does not match anysio-pms.local.');
    }
    console.log(`Anysio is discoverable at https://anysio-pms.local/login on ${interfaceName}. Keep this process and the web server (Docker or XAMPP Apache) running.`);
} catch (error) {
    if (!stopping) {
        console.error(`Local discovery failed: ${error.message}`);
        await stop(1);
    }
}
