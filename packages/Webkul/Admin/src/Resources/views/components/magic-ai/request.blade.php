@pushOnce('scripts')
    <script type="module">
        const aiRequestId = () => {
            const bytes = crypto.getRandomValues(new Uint8Array(16));

            bytes[6] = (bytes[6] & 15) | 64;
            bytes[8] = (bytes[8] & 63) | 128;

            const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');

            return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
        };

        app.config.globalProperties.$aiRequest = {
            id: aiRequestId,

            start(cancelUrl = null) {
                const controller = new AbortController();
                const id = aiRequestId();

                return {
                    id,

                    signal: controller.signal,

                    cancel() {
                        if (cancelUrl) {
                            app.config.globalProperties.$axios.post(cancelUrl, { request_id: id }).catch(() => {});
                        }

                        controller.abort();
                    },
                };
            },

            isCancelled(error) {
                return error?.code === 'ERR_CANCELED' || error?.name === 'CanceledError' || error?.name === 'AbortError';
            },
        };
    </script>
@endPushOnce
