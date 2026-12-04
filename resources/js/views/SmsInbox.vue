<script setup>
import axios from 'axios'
import { useUserStore } from '@/stores/user'

const endpoint = (window.appConfig.subdirectory || '') + '/sms-inbox/messages'
const user = useUserStore()
const messages = ref([])
const busy = ref(false)
const failed = ref(false)

async function refresh() {
    busy.value = true
    failed.value = false
    messages.value = []
    try {
        const response = await axios.get(endpoint, { headers: { Accept: 'application/json' }, timeout: 10000 })
        messages.value = response.data.messages
    } catch (error) {
        if (error.response?.status === 401) user.tossOut()
        if (error.response?.status === 418) user.logout({ kicked: true })
        failed.value = true
    } finally {
        busy.value = false
    }
}

const clearError = ref(false)

async function clearMessages(ids) {
    if (!ids.length || busy.value || !window.confirm('Clear the selected messages for everyone in this inbox?')) return
    busy.value = true
    clearError.value = false
    try {
        await axios.delete(endpoint, { data: { ids }, headers: { Accept: 'application/json' }, timeout: 10000 })
        const removed = new Set(ids)
        messages.value = messages.value.filter(message => !removed.has(message.id))
    } catch (error) {
        if (error.response?.status === 401) user.tossOut()
        if (error.response?.status === 418) user.logout({ kicked: true })
        clearError.value = true
    } finally {
        busy.value = false
    }
}

onMounted(refresh)
</script>

<template>
    <StackLayout>
        <template #content>
            <section class="section">
                <RouterLink :to="{ name: 'accounts' }">Authenticators</RouterLink>
                <h1 class="title mt-4">SMS inbox</h1>
                <button class="button mb-4" type="button" :disabled="busy" @click="refresh">Refresh</button>
                <button v-if="messages.length" type="button" class="button mb-4 ml-2" :disabled="busy" @click="clearMessages(messages.map(message => message.id))">Clear inbox</button>
                <p v-if="clearError" role="alert">Couldn’t clear messages. Refresh and try again.</p>
                <p v-if="busy" role="status">Updating inbox…</p>
                <p v-else-if="failed" role="alert">Couldn’t load messages. Try refreshing.</p>
                <p v-else-if="!messages.length">No messages yet.</p>
                <article v-for="message in messages" :key="message.id" class="box">
                    <strong>{{ message.sender }}</strong>
                    <time class="ml-2" :datetime="message.received_at">{{ new Date(message.received_at).toLocaleString() }}</time>
                    <p class="sms-body">{{ message.body }}</p>
                    <button type="button" class="button is-small mt-2" :disabled="busy" @click="clearMessages([message.id])">Clear message</button>
                </article>
            </section>
        </template>
    </StackLayout>
</template>

<style scoped>
.sms-body { white-space: pre-wrap; overflow-wrap: anywhere; }
</style>
