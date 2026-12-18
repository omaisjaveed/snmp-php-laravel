/**
 * SNMP Device Simulator
 * ---------------------
 * Starts real SNMP agents (UDP) that answer genuine SNMP requests,
 * simulating a small office network: router, switch and a Linux server.
 *
 * Usage:
 *   node simulator.js            # normal run
 *   node simulator.js --verbose  # log every incoming request
 *
 * Serves:
 *   - MIB-II system group (sysDescr, sysObjectID, sysUptime, sysName, sysLocation)
 *   - ifTable (MIB-II) + ifXTable (64-bit counters) with live traffic counters
 *   - Cisco-style CPU/memory OIDs  (router & switch)
 *   - UCD-SNMP CPU/memory OIDs     (Linux server)
 */

const fs = require('fs');
const path = require('path');
const snmp = require('net-snmp');

const CONFIG_FILE = path.join(__dirname, 'devices.json');
const VERBOSE = process.argv.includes('--verbose');

const COUNTER32_MAX = 0xffffffff;
const config = JSON.parse(fs.readFileSync(CONFIG_FILE, 'utf8'));

const clamp = (value, min, max) => Math.min(max, Math.max(min, value));

// net-snmp serializes Counter64 varbinds from an 8-byte Buffer; convert numbers.
const counter64 = (value) => {
    const buf = Buffer.alloc(8);
    buf.writeBigUInt64BE(BigInt(Math.round(value)));
    return buf;
};

// ---------------------------------------------------------------------------
// Provider definitions
// ---------------------------------------------------------------------------

const SYSTEM_SCALARS = [
    { name: 'sysDescr', oid: '1.3.6.1.2.1.1.1', type: snmp.ObjectType.OctetString },
    { name: 'sysObjectID', oid: '1.3.6.1.2.1.1.2', type: snmp.ObjectType.OID },
    { name: 'sysUptime', oid: '1.3.6.1.2.1.1.3', type: snmp.ObjectType.TimeTicks },
    { name: 'sysContact', oid: '1.3.6.1.2.1.1.4', type: snmp.ObjectType.OctetString },
    { name: 'sysName', oid: '1.3.6.1.2.1.1.5', type: snmp.ObjectType.OctetString },
    { name: 'sysLocation', oid: '1.3.6.1.2.1.1.6', type: snmp.ObjectType.OctetString },
];

const IF_TABLE_COLUMNS = [
    { number: 1, name: 'ifIndex', type: snmp.ObjectType.Integer, maxAccess: snmp.MaxAccess['read-only'] },
    { number: 2, name: 'ifDescr', type: snmp.ObjectType.OctetString, maxAccess: snmp.MaxAccess['read-only'] },
    { number: 3, name: 'ifType', type: snmp.ObjectType.Integer, maxAccess: snmp.MaxAccess['read-only'] },
    { number: 4, name: 'ifMtu', type: snmp.ObjectType.Integer, maxAccess: snmp.MaxAccess['read-only'] },
    { number: 5, name: 'ifSpeed', type: snmp.ObjectType.Gauge, maxAccess: snmp.MaxAccess['read-only'] },
    { number: 6, name: 'ifPhysAddress', type: snmp.ObjectType.OctetString, maxAccess: snmp.MaxAccess['read-only'] },
    { number: 7, name: 'ifOperStatus', type: snmp.ObjectType.Integer, maxAccess: snmp.MaxAccess['read-only'] },
    { number: 8, name: 'ifAdminStatus', type: snmp.ObjectType.Integer, maxAccess: snmp.MaxAccess['read-only'] },
    { number: 9, name: 'ifLastChange', type: snmp.ObjectType.TimeTicks, maxAccess: snmp.MaxAccess['read-only'] },
    { number: 10, name: 'ifInOctets', type: snmp.ObjectType.Counter, maxAccess: snmp.MaxAccess['read-only'] },
    { number: 11, name: 'ifInUcastPkts', type: snmp.ObjectType.Counter, maxAccess: snmp.MaxAccess['read-only'] },
    { number: 13, name: 'ifInDiscards', type: snmp.ObjectType.Counter, maxAccess: snmp.MaxAccess['read-only'] },
    { number: 14, name: 'ifInErrors', type: snmp.ObjectType.Counter, maxAccess: snmp.MaxAccess['read-only'] },
    { number: 16, name: 'ifOutOctets', type: snmp.ObjectType.Counter, maxAccess: snmp.MaxAccess['read-only'] },
    { number: 17, name: 'ifOutUcastPkts', type: snmp.ObjectType.Counter, maxAccess: snmp.MaxAccess['read-only'] },
    { number: 19, name: 'ifOutDiscards', type: snmp.ObjectType.Counter, maxAccess: snmp.MaxAccess['read-only'] },
    { number: 20, name: 'ifOutErrors', type: snmp.ObjectType.Counter, maxAccess: snmp.MaxAccess['read-only'] },
];

const IF_X_TABLE_COLUMNS = [
    { number: 1, name: 'ifName', type: snmp.ObjectType.OctetString, maxAccess: snmp.MaxAccess['read-only'] },
    { number: 6, name: 'ifHCInOctets', type: snmp.ObjectType.Counter64, maxAccess: snmp.MaxAccess['read-only'] },
    { number: 7, name: 'ifHCInUcastPkts', type: snmp.ObjectType.Counter64, maxAccess: snmp.MaxAccess['read-only'] },
    { number: 10, name: 'ifHCOutOctets', type: snmp.ObjectType.Counter64, maxAccess: snmp.MaxAccess['read-only'] },
    { number: 11, name: 'ifHCOutUcastPkts', type: snmp.ObjectType.Counter64, maxAccess: snmp.MaxAccess['read-only'] },
    { number: 15, name: 'ifHighSpeed', type: snmp.ObjectType.Gauge, maxAccess: snmp.MaxAccess['read-only'] },
];

// Cisco process CPU table: cpmCPUTotal5minRev is column 7, indexed by column 1.
const CISCO_CPU_PROVIDER = {
    name: 'cpmCPUTotalTable',
    type: snmp.MibProviderType.Table,
    oid: '1.3.6.1.4.1.9.9.109.1.1.1.1',
    tableColumns: [
        { number: 1, name: 'cpmCPUTotalIndex', type: snmp.ObjectType.Integer, maxAccess: snmp.MaxAccess['read-only'] },
        { number: 7, name: 'cpmCPUTotal5minRev', type: snmp.ObjectType.Integer, maxAccess: snmp.MaxAccess['read-only'] },
    ],
    tableIndex: [{ columnName: 'cpmCPUTotalIndex' }],
};

// Cisco memory pool table: used = column 5, free = column 6, indexed by column 1.
const CISCO_MEMORY_PROVIDER = {
    name: 'ciscoMemoryPoolTable',
    type: snmp.MibProviderType.Table,
    oid: '1.3.6.1.4.1.9.9.48.1.1.1',
    tableColumns: [
        { number: 1, name: 'ciscoMemoryPoolType', type: snmp.ObjectType.Integer, maxAccess: snmp.MaxAccess['read-only'] },
        { number: 2, name: 'ciscoMemoryPoolName', type: snmp.ObjectType.OctetString, maxAccess: snmp.MaxAccess['read-only'] },
        { number: 5, name: 'ciscoMemoryPoolUsed', type: snmp.ObjectType.Counter, maxAccess: snmp.MaxAccess['read-only'] },
        { number: 6, name: 'ciscoMemoryPoolFree', type: snmp.ObjectType.Counter, maxAccess: snmp.MaxAccess['read-only'] },
    ],
    tableIndex: [{ columnName: 'ciscoMemoryPoolType' }],
};

// ---------------------------------------------------------------------------
// Simulated device
// ---------------------------------------------------------------------------

class SimulatedDevice {
    constructor(cfg) {
        this.cfg = cfg;
        this.agents = [];
        this.mibs = [];
        this.startedAt = Date.now();

        this.cpuPercent = cfg.cpu ? cfg.cpu.basePercent : 0;
        this.memoryUsedPercent = cfg.memory ? cfg.memory.baseUsedPercent : 0;

        this.baseUptimeTicks = cfg.bootMinutesAgo * 6000; // 100 ticks/second

        this.interfaces = cfg.interfaces.map((i) => ({
            ...i,
            macHex: i.mac ? i.mac.replace(/:/g, '') : '',
            inOctets: Math.floor(Math.random() * 1_000_000),
            outOctets: Math.floor(Math.random() * 1_000_000),
            inPkts: Math.floor(Math.random() * 10_000),
            outPkts: Math.floor(Math.random() * 10_000),
        }));
    }

    start() {
        const options = {
            port: this.cfg.port,
            address: config.listenHost,
            disableAuthorization: false,
            accessControlModelType: snmp.AccessControlModelType.Simple,
        };

        const agent = snmp.createAgent(options, (error, data) => {
            if (error) {
                console.error(`[${this.cfg.sysName}] request error:`, error.message);
                return;
            }
            if (VERBOSE && data && data.pdu) {
                const oids = data.pdu.varbinds.map((v) => v.oid).join(', ');
                console.log(`[${this.cfg.sysName}] ${data.pdu.type} ${oids}`);
            }
        });

        const authorizer = agent.getAuthorizer();

        if (this.cfg.snmpVersion === 'v3') {
            const user = this.cfg.v3User;
            authorizer.addUser({
                name: user.name,
                level: snmp.SecurityLevel.authPriv,
                authProtocol: snmp.AuthProtocols[user.authProtocol] || snmp.AuthProtocols.sha,
                authKey: user.authKey,
                privProtocol: snmp.PrivProtocols[user.privProtocol] || snmp.PrivProtocols.aes,
                privKey: user.privKey,
            });
        } else {
            for (const community of this.cfg.communities || ['public']) {
                authorizer.addCommunity(community);
            }
        }

        this.registerProviders(agent);
        this.agents.push(agent);
        this.mibs.push(agent.getMib());

        const auth = this.cfg.snmpVersion === 'v3'
            ? `SNMPv3 user=${this.cfg.v3User.name} (${this.cfg.v3User.authProtocol}/${this.cfg.v3User.privProtocol})`
            : `SNMP${this.cfg.snmpVersion} community=${this.cfg.communities.join('/')}`;

        console.log(`  [UP] ${this.cfg.name} on ${config.listenHost}:${this.cfg.port} (${auth}, ${this.interfaces.length} interfaces)`);
    }

    registerProviders(agent) {
        // System group
        for (const scalar of SYSTEM_SCALARS) {
            agent.registerProvider({
                name: scalar.name,
                type: snmp.MibProviderType.Scalar,
                oid: scalar.oid,
                scalarType: scalar.type,
                maxAccess: snmp.MaxAccess['read-only'],
            });
        }

        agent.registerProvider({
            name: 'ifTable',
            type: snmp.MibProviderType.Table,
            oid: '1.3.6.1.2.1.2.2.1',
            tableColumns: IF_TABLE_COLUMNS,
            tableIndex: [{ columnName: 'ifIndex' }],
            maxAccess: snmp.MaxAccess['not-accessible'],
        });

        agent.registerProvider({
            name: 'ifXTable',
            type: snmp.MibProviderType.Table,
            oid: '1.3.6.1.2.1.31.1.1.1',
            tableColumns: IF_X_TABLE_COLUMNS,
            tableIndex: [{ columnName: 'ifName' }],
            maxAccess: snmp.MaxAccess['not-accessible'],
        });

        // ifXTable's official INDEX is ifName; rows are added in the same
        // order as ifTable so both tables stay aligned.

        const deviceKind = this.cfg.deviceType;
        if (deviceKind === 'router' || deviceKind === 'switch' || deviceKind === 'firewall') {
            agent.registerProvider(CISCO_CPU_PROVIDER);
            agent.registerProvider(CISCO_MEMORY_PROVIDER);
        } else {
            // Linux / generic server: UCD-SNMP style scalars.
            agent.registerProvider({
                name: 'ssCpuIdle',
                type: snmp.MibProviderType.Scalar,
                oid: '1.3.6.1.4.1.2021.11.11',
                scalarType: snmp.ObjectType.Integer,
                maxAccess: snmp.MaxAccess['read-only'],
            });
            agent.registerProvider({
                name: 'memTotalReal',
                type: snmp.MibProviderType.Scalar,
                oid: '1.3.6.1.4.1.2021.4.5',
                scalarType: snmp.ObjectType.Integer,
                maxAccess: snmp.MaxAccess['read-only'],
            });
            agent.registerProvider({
                name: 'memAvailReal',
                type: snmp.MibProviderType.Scalar,
                oid: '1.3.6.1.4.1.2021.4.6',
                scalarType: snmp.ObjectType.Integer,
                maxAccess: snmp.MaxAccess['read-only'],
            });
        }

        this.seedValues(agent);
    }

    seedValues(agent) {
        const mib = agent.getMib();

        mib.setScalarValue('sysDescr', this.cfg.sysDescr);
        mib.setScalarValue('sysObjectID', this.cfg.sysObjectID);
        mib.setScalarValue('sysContact', 'Simulator Admin <admin@simulator.local>');
        mib.setScalarValue('sysName', this.cfg.sysName);
        mib.setScalarValue('sysLocation', this.cfg.sysLocation);
        mib.setScalarValue('sysUptime', this.currentUptimeTicks());

        for (const iface of this.interfaces) {
            const isLoopback = iface.ifIndex === 1 && iface.name === 'lo';
            const ifType = isLoopback ? 24 : 6; // softwareLoopback : ethernetCsmacd
            const physAddress = iface.macHex ? Buffer.from(iface.macHex, 'hex') : Buffer.alloc(0);

            mib.addTableRow('ifTable', [
                iface.ifIndex,                    // 1 ifIndex
                iface.descr,                      // 2 ifDescr
                ifType,                           // 3 ifType
                isLoopback ? 65536 : 1500,        // 4 ifMtu
                iface.speedMbps * 1_000_000,      // 5 ifSpeed
                physAddress,                      // 6 ifPhysAddress
                iface.operStatus,                 // 7 ifOperStatus
                1,                                // 8 ifAdminStatus (up)
                100,                              // 9 ifLastChange
                iface.inOctets % COUNTER32_MAX,   // 10 ifInOctets
                iface.inPkts % COUNTER32_MAX,     // 11 ifInUcastPkts
                0,                                // 13 ifInDiscards
                0,                                // 14 ifInErrors
                iface.outOctets % COUNTER32_MAX,  // 16 ifOutOctets
                iface.outPkts % COUNTER32_MAX,    // 17 ifOutUcastPkts
                0,                                // 19 ifOutDiscards
                0,                                // 20 ifOutErrors
            ]);

            mib.addTableRow('ifXTable', [
                iface.name,                       // 1 ifName
                counter64(iface.inOctets),        // 6 ifHCInOctets
                counter64(iface.inPkts),          // 7 ifHCInUcastPkts
                counter64(iface.outOctets),       // 10 ifHCOutOctets
                counter64(iface.outPkts),         // 11 ifHCOutUcastPkts
                iface.speedMbps,                  // 15 ifHighSpeed
            ]);
        }

        if (this.cfg.deviceType === 'router' || this.cfg.deviceType === 'switch' || this.cfg.deviceType === 'firewall') {
            mib.addTableRow('cpmCPUTotalTable', [1, Math.round(this.cpuPercent)]);
            const totalBytes = (this.cfg.memory ? this.cfg.memory.totalMb : 512) * 1024 * 1024;
            const usedBytes = Math.floor(totalBytes * this.memoryUsedPercent / 100);
            mib.addTableRow('ciscoMemoryPoolTable', [1, 'Processor', usedBytes, totalBytes - usedBytes]);
        } else {
            mib.setScalarValue('ssCpuIdle', Math.round(100 - this.cpuPercent));
            const totalKb = (this.cfg.memory ? this.cfg.memory.totalMb : 1024) * 1024;
            mib.setScalarValue('memTotalReal', totalKb);
            mib.setScalarValue('memAvailReal', Math.round(totalKb * (100 - this.memoryUsedPercent) / 100));
        }
    }

    currentUptimeTicks() {
        const elapsedTicks = Math.floor((Date.now() - this.startedAt) / 10);
        return (this.baseUptimeTicks + elapsedTicks) % COUNTER32_MAX;
    }

    tick() {
        // Evolve CPU / memory around configured base values.
        if (this.cfg.cpu) {
            const jitter = (Math.random() * 2 - 1) * this.cfg.cpu.jitter;
            this.cpuPercent = clamp(this.cpuPercent + jitter * 0.4, 0, 100);
            this.cpuPercent = clamp(
                this.cfg.cpu.basePercent + (this.cpuPercent - this.cfg.cpu.basePercent) * 0.9,
                1,
                100
            );
        }

        if (this.cfg.memory) {
            const jitter = (Math.random() * 2 - 1) * this.cfg.memory.jitter;
            this.memoryUsedPercent = clamp(
                this.cfg.memory.baseUsedPercent + jitter,
                5,
                98
            );
        }

        // Advance interface traffic.
        for (const iface of this.interfaces) {
            if (iface.operStatus !== 1) {
                continue;
            }

            const variance = 0.7 + Math.random() * 0.6;
            const inBytes = Math.floor(iface.inMbps * 125_000 * variance);
            const outBytes = Math.floor(iface.outMbps * 125_000 * variance);
            const inPktDelta = Math.floor(inBytes / 800) + 1;
            const outPktDelta = Math.floor(outBytes / 800) + 1;

            iface.inOctets += inBytes;
            iface.outOctets += outBytes;
            iface.inPkts += inPktDelta;
            iface.outPkts += outPktDelta;
        }

        this.pushValuesToMibs();
    }

    pushValuesToMibs() {
        const uptime = this.currentUptimeTicks();

        for (const mib of this.mibs) {
            mib.setScalarValue('sysUptime', uptime);

            if (this.cfg.cpu) {
                const cpuRounded = Math.round(this.cpuPercent);
                if (this.cfg.deviceType === 'router' || this.cfg.deviceType === 'switch' || this.cfg.deviceType === 'firewall') {
                    mib.setTableSingleCell('cpmCPUTotalTable', 7, [1], cpuRounded);
                    if (this.cfg.memory) {
                        const totalBytes = this.cfg.memory.totalMb * 1024 * 1024;
                        const usedBytes = Math.floor(totalBytes * this.memoryUsedPercent / 100);
                        mib.setTableSingleCell('ciscoMemoryPoolTable', 5, [1], usedBytes);
                        mib.setTableSingleCell('ciscoMemoryPoolTable', 6, [1], totalBytes - usedBytes);
                    }
                } else {
                    mib.setScalarValue('ssCpuIdle', 100 - cpuRounded);
                    if (this.cfg.memory) {
                        const totalKb = this.cfg.memory.totalMb * 1024;
                        mib.setScalarValue('memTotalReal', totalKb);
                        mib.setScalarValue('memAvailReal', Math.round(totalKb * (100 - this.memoryUsedPercent) / 100));
                    }
                }
            }

            for (const iface of this.interfaces) {
                mib.setTableSingleCell('ifTable', 7, [iface.ifIndex], iface.operStatus);
                mib.setTableSingleCell('ifTable', 10, [iface.ifIndex], iface.inOctets % COUNTER32_MAX);
                mib.setTableSingleCell('ifTable', 11, [iface.ifIndex], iface.inPkts % COUNTER32_MAX);
                mib.setTableSingleCell('ifTable', 16, [iface.ifIndex], iface.outOctets % COUNTER32_MAX);
                mib.setTableSingleCell('ifTable', 17, [iface.ifIndex], iface.outPkts % COUNTER32_MAX);

                mib.setTableSingleCell('ifXTable', 6, [iface.name], counter64(iface.inOctets));
                mib.setTableSingleCell('ifXTable', 7, [iface.name], counter64(iface.inPkts));
                mib.setTableSingleCell('ifXTable', 10, [iface.name], counter64(iface.outOctets));
                mib.setTableSingleCell('ifXTable', 11, [iface.name], counter64(iface.outPkts));
            }
        }
    }

    stop() {
        for (const agent of this.agents) {
            try {
                agent.close();
            } catch (error) {
                // ignore close errors during shutdown
            }
        }
    }
}

// ---------------------------------------------------------------------------
// Main
// ---------------------------------------------------------------------------

const devices = config.devices.map((cfg) => new SimulatedDevice(cfg));

console.log('SNMP Simulator starting...');
console.log(`Config: ${CONFIG_FILE}`);

let started = 0;
for (const device of devices) {
    try {
        device.start();
        started++;
    } catch (error) {
        console.error(`  [FAIL] ${device.cfg.name} on port ${device.cfg.port}: ${error.message}`);
    }
}

if (started === 0) {
    console.error('No devices could start. Exiting.');
    process.exit(1);
}

console.log(`${started}/${devices.length} agents listening.`);

let tickCount = 0;
const tickTimer = setInterval(() => {
    for (const device of devices) {
        try {
            device.tick();
        } catch (error) {
            console.error(`tick error on ${device.cfg.sysName}: ${error.message}`);
        }
    }
    tickCount++;

    if (tickCount % 30 === 0) {
        const summary = devices
            .map((d) => `${d.cfg.sysName} cpu=${Math.round(d.cpuPercent)}% mem=${Math.round(d.memoryUsedPercent)}%`)
            .join(' | ');
        console.log(`tick ${tickCount}: ${summary}`);
    }
}, config.tickIntervalMs || 1000);

function shutdown() {
    console.log('\nShutting down simulator...');
    clearInterval(tickTimer);
    for (const device of devices) {
        device.stop();
    }
    process.exit(0);
}

process.on('SIGINT', shutdown);
process.on('SIGTERM', shutdown);
