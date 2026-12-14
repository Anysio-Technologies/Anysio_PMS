import '@homebridge/ciao';
import dgram from 'node:dgram';
import { networkInterfaces } from 'node:os';
import { DNSPacket } from '@homebridge/ciao/lib/coder/DNSPacket.js';
import { Question } from '@homebridge/ciao/lib/coder/Question.js';

// Query mDNS directly; a hosts-file entry alone must not count as working discovery.
const interfaceName = process.env.ANYSIO_MDNS_INTERFACE || 'Wi-Fi';
const address = networkInterfaces()[interfaceName]?.find(item => item.family === 'IPv4' && !item.internal)?.address;
if (!address) throw new Error(`No IPv4 address is available on ${interfaceName}.`);
const socket = dgram.createSocket('udp4');
const packet = DNSPacket.createDNSQueryPacket({ questions: [new Question('anysio-pms.local.', 1, true)] }).encode();
let timer, repeat, finished = false;

function finish(error, resolved) {
    if (finished) return;
    finished = true;
    clearTimeout(timer);
    clearInterval(repeat);
    if (error) { console.error(error); process.exitCode = 1; }
    else console.log(`mDNS resolved anysio-pms.local to ${resolved} through ${interfaceName}.`);
    socket.close();
}
socket.on('error', error => finish(error.message));
socket.on('message', (buffer, remote) => {
    try {
        const response = DNSPacket.decode(remote, buffer);
        const answer = [...response.answers.values(), ...response.additionals.values()]
            .find(record => record.name.toLowerCase() === 'anysio-pms.local.' && record.type === 1);
        if (answer && answer.ipAddress === address) finish(null, answer.ipAddress);
        else if (answer) finish(`anysio-pms.local resolves to ${answer.ipAddress}, but this laptop uses ${address}. Check for a hostname conflict.`);
    } catch { /* Ignore unrelated multicast traffic. */ }
});
socket.bind(0, address, () => {
    socket.setMulticastInterface(address);
    const send = () => socket.send(packet, 5353, '224.0.0.251');
    send();
    repeat = setInterval(send, 1000);
    timer = setTimeout(() => finish('No anysio-pms.local mDNS response. Check the discovery process, firewall and Wi-Fi multicast support.'), 5000);
});
