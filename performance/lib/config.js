/**
 * Settings shared by the scenarios: the target API, its credentials and the load profiles.
 *
 * @author Claude
 */

/**
 * Address of the tested API, without its trailing slash.
 *
 * @author Claude
 */
export const API_URL = ( __ENV.RAVEN_API_URL || "http://localhost:8000" ).replace( /\/+$/, "" );

/**
 * Administrator API key, which creates and deletes the links of a run.
 *
 * @author Claude
 */
export const ADMIN_API_KEY = __ENV.RAVEN_ADMIN_API_KEY || "";

/**
 * Access key sent by the simulated visitors, to go through the rate limit, the CAPTCHA and a private API.
 *
 * @author Claude
 */
export const ACCESS_KEY = __ENV.RAVEN_ACCESS_KEY || "";

/**
 * Slug prefix of every link a run creates: the cleanup deletes the links that carry it.
 *
 * @author Claude
 */
export const SLUG_PREFIX = "k6-raven-";

/**
 * Stages of each load profile, the target being a multiple of the base rate of the scenario.
 *
 * @type {Record<string, { duration: string, target: number }[]>}
 * @author Claude
 */
const PROFILES = {
    smoke: [
        { duration: "30s", target: 0.1 }
    ],
    load: [
        { duration: "1m", target: 1 },
        { duration: "5m", target: 1 },
        { duration: "30s", target: 0 }
    ],
    stress: [
        { duration: "2m", target: 1 },
        { duration: "2m", target: 2 },
        { duration: "2m", target: 4 },
        { duration: "2m", target: 8 },
        { duration: "1m", target: 0 }
    ],
    spike: [
        { duration: "1m", target: 1 },
        { duration: "10s", target: 10 },
        { duration: "1m", target: 10 },
        { duration: "10s", target: 1 },
        { duration: "2m", target: 1 }
    ],
    soak: [
        { duration: "2m", target: 1 },
        { duration: "1h", target: 1 },
        { duration: "1m", target: 0 }
    ]
};

/**
 * Builds the k6 options of a scenario for the profile of `RAVEN_PROFILE`, `smoke` by default.
 * The arrival rate is fixed, whatever the response time: a slow API gets requests piling up, as it would from real
 *  visitors, where a fixed number of looping users would slow down with it and hide the bottleneck.
 * The thresholds only read the requests of the scenario, not those of its setup and cleanup. The tags leave the full
 *  URL out: each slug would otherwise create its own series in Prometheus.
 *
 * @param {string} scenario - Name of the scenario, found in the `scenario` and `testid` tags.
 * @param {{ rate: number, p95: number }} settings - Iterations started each second at the base rate, unless
 *  `RAVEN_RATE` gives another one, and highest accepted 95th percentile of the response time, in milliseconds.
 * @returns {object} The `options` export of the script.
 * @throws {Error} When the profile or the rate is invalid.
 * @author Claude
 */
export const createOptions = ( scenario, { rate, p95 } ) =>
{
    const profile = __ENV.RAVEN_PROFILE || "smoke";
    const stages = PROFILES[ profile ];
    const baseRate = Number( __ENV.RAVEN_RATE || rate );

    if ( !stages )
    {
        const profiles = Object.keys( PROFILES ).join( ", " );

        throw new Error( `Unknown profile "${ profile }", expected one of: ${ profiles }.` );
    }

    if ( !Number.isFinite( baseRate ) || baseRate <= 0 )
    {
        throw new Error( "RAVEN_RATE must be a positive number." );
    }

    const toRate = ( target ) => ( target === 0 ? 0 : Math.max( 1, Math.round( target * baseRate ) ) );

    return {
        tags: { testid: `${ scenario }-${ profile }` },
        scenarios: {
            [ scenario ]: {
                executor: "ramping-arrival-rate",
                startRate: 1,
                timeUnit: "1s",
                preAllocatedVUs: 50,
                maxVUs: 1000,
                stages: stages.map( ( { duration, target } ) => ( { duration, target: toRate( target ) } ) )
            }
        },
        thresholds: {
            [ `http_req_failed{scenario:${ scenario }}` ]: [ "rate<0.01" ],
            [ `http_req_duration{scenario:${ scenario }}` ]: [ `p(95)<${ p95 }` ],
            dropped_iterations: [ "count<1" ]
        },
        systemTags: [ "status", "method", "name", "scenario", "expected_response", "error_code", "check" ],
        setupTimeout: "2m",
        teardownTimeout: "15m",
        summaryTrendStats: [ "avg", "med", "p(95)", "p(99)", "max" ]
    };
};
