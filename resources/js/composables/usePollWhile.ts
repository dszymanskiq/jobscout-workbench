import { usePoll } from '@inertiajs/vue3';
import { watch, type WatchSource } from 'vue';

export function usePollWhile(active: WatchSource<boolean>, only: string[]): void {
    const { start, stop } = usePoll(2000, { only }, { autoStart: false });

    watch(active, (value) => value ? start() : stop(), { immediate: true });
}
