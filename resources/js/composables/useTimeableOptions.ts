import { useDebounceFn } from '@vueuse/core';
import axios from 'axios';
import { ref } from 'vue';
import { timeableOptions } from '@/routes/time-entries';
import type { TimeEntryWorkItem } from '@/types';

export function useTimeableOptions(type: () => string) {
    const options = ref<TimeEntryWorkItem[]>([]);
    const search = ref('');
    const loading = ref(false);
    const error = ref<string | null>(null);

    // Only the newest request may update the list.
    let latestRequest = 0;

    async function load(): Promise<void> {
        const request = ++latestRequest;

        error.value = null;

        if (!type()) {
            options.value = [];
            loading.value = false;

            return;
        }

        loading.value = true;

        try {
            const response = await axios.get<TimeEntryWorkItem[]>(
                timeableOptions.url({
                    query: { type: type(), search: search.value },
                }),
            );

            if (request === latestRequest) {
                options.value = response.data;
            }
        } catch {
            if (request === latestRequest) {
                options.value = [];
                error.value = 'Work items could not be loaded.';
            }
        } finally {
            if (request === latestRequest) {
                loading.value = false;
            }
        }
    }

    const debouncedLoad = useDebounceFn(load, 300);

    function onSearch(value: string): void {
        search.value = value;
        debouncedLoad();
    }

    function reset(): void {
        search.value = '';
        options.value = [];
    }

    return { options, search, loading, error, load, onSearch, reset };
}
