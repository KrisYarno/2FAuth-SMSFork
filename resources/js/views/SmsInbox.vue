<script setup>
import axios from 'axios'
import { useNotify } from '@2fauth/ui'
import { useUserStore } from '@/stores/user'

const endpoint = (window.appConfig.subdirectory || '') + '/sms-inbox/messages'
const user = useUserStore()
const notify = useNotify()
const messages = ref([])
const phoneNumber = ref('')
const busy = ref(false)
const failed = ref(false)

const loaded = ref(false)
const pollInterval = 10000
let delay = pollInterval
let timer
let active = false
let request

function schedule() {
    clearTimeout(timer)
    if (active && !document.hidden) timer = setTimeout(() => refresh(true), delay)
}

async function refresh(automatic = false) {
    if (!active || busy.value || (automatic && document.hidden)) return
    clearTimeout(timer)
    busy.value = true
    request = new AbortController()
    try {
        const url = automatic ? (window.appConfig.subdirectory || '') + '/sms-inbox/poll' : endpoint
        const response = await axios.get(url, { headers: { Accept: 'application/json' }, timeout: 10000, signal: request.signal })
        const next = response.data.messages
        if (!Array.isArray(next)) throw new Error('Missing inbox data')
        if (loaded.value && !document.hidden) {
            const previous = new Set(messages.value.map(message => message.id))
            const count = next.filter(message => !previous.has(message.id)).length
            if (count) notify.info({ text: count === 1 ? 'New SMS received' : count + ' new SMS messages', duration: 5000 })
        }
        phoneNumber.value = response.data.phone_number || ''
        messages.value = next
        loaded.value = true
        failed.value = false
        delay = pollInterval
    } catch (error) {
        if (axios.isCancel(error)) return
        const status = error.response?.status
        if ([401, 403, 418].includes(status)) {
            phoneNumber.value = ''
            active = false
            messages.value = []
            if (status === 401) user.tossOut()
            if (status === 418) user.logout({ kicked: true })
        }
        failed.value = true
        delay = Math.min(60000, delay * 2)
    } finally {
        busy.value = false
        schedule()
    }
}

function visibilityChanged() {
    clearTimeout(timer)
    if (!document.hidden) refresh(true)
}

const clearError = ref(false)

async function clearMessages(ids) {
    if (!ids.length || busy.value || !window.confirm('Clear the selected messages for everyone in this inbox?')) return
    busy.value = true
    clearTimeout(timer)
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
        schedule()
    }
}

onMounted(() => {
    active = true
    document.addEventListener('visibilitychange', visibilityChanged)
    if (!document.hidden) refresh()
})
onBeforeUnmount(() => {
    active = false
    clearTimeout(timer)
    request?.abort()
    document.removeEventListener('visibilitychange', visibilityChanged)
})
</script>

<template>
    <StackLayout>
        <template #content>
            <section class="section">
                <RouterLink :to="{ name: 'accounts' }">Authenticators</RouterLink>
                <h1 class="title mt-4">SMS inbox</h1>
                <p v-if="phoneNumber" class="mb-4">Receiving number <strong dir="ltr">{{ phoneNumber }}</strong></p>
                <button class="button mb-4" type="button" :disabled="busy" @click="refresh()">Refresh</button>
                <button v-if="messages.length" type="button" class="button mb-4 ml-2" :disabled="busy" @click="clearMessages(messages.map(message => message.id))">Clear inbox</button>
                <p v-if="clearError" role="alert">Couldn’t clear messages. Refresh and try again.</p>
                <p v-if="busy && !loaded" role="status">Updating inbox…</p>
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
