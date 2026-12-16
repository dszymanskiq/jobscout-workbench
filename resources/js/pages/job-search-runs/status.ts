export function resultLabel(run: { status: string; reason: string | null; agent: string }) {
    switch (run.reason) {
        case 'limit_reached': return 'Limit reached';
        case 'sources_exhausted': return 'Search complete';
        case 'partial_coverage': return 'Partial coverage';
        case 'time_budget': return 'Time limit reached';
        case 'agent_unavailable': return `${run.agent} unavailable`;
        case 'agent_failure': return `${run.agent} failed`;
        default:
            if (run.status === 'queued') return 'Queued';
            if (run.status === 'running') return 'Searching…';
            return run.status === 'failed' ? 'Search failed' : 'Finished';
    }
}
