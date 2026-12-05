<script setup>
import axios from 'axios'
import { useNotify } from '@2fauth/ui'
import { useUserStore } from '@/stores/user'

const endpoint = (window.appConfig.subdirectory || '') + '/sms-inbox/messages'
const user = useUserStore()
const notify = useNotify()
const messages = ref([])
const phoneNumber = ref('')
const lastChecked = ref(null)
const newIds = ref(new Set())
const accessDenied = ref(false)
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
            newIds.value = new Set(next.filter(message => !previous.has(message.id)).map(message => message.id))
            const count = newIds.value.size
            if (count) notify.info({ text: count === 1 ? 'New SMS received' : count + ' new SMS messages', duration: 5000 })
        } else {
            newIds.value = new Set()
        }
        lastChecked.value = new Date().toLocaleTimeString()
        phoneNumber.value = response.data.phone_number || ''
        messages.value = next
        loaded.value = true
        failed.value = false
        delay = pollInterval
    } catch (error) {
        if (axios.isCancel(error)) return
        if (handleAccessError(error)) return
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

function handleAccessError(error) {
    const status = error.response?.status
    if (![401, 403, 418, 419].includes(status)) return false
    active = false
    messages.value = []
    phoneNumber.value = ''
    lastChecked.value = null
    accessDenied.value = true
    if (status !== 403) {
        notify.warn({ text: 'Sign in again to open the SMS inbox.' })
        user.tossOut()
    }
    return true
}

async function copyNumber() {
    try {
        await navigator.clipboard.writeText(phoneNumber.value)
        notify.success({ text: 'Receiving number copied.' })
    } catch {
        notify.warn({ text: 'Select the receiving number to copy it manually.' })
    }
}

function receivedTime(stamp) {
    const date = new Date(stamp)
    const fraction = stamp.match(/T\d{2}:\d{2}:\d{2}\.(\d+)/)?.[1]
    if (!fraction) return date.toLocaleString()
    return new Intl.DateTimeFormat(undefined, { dateStyle: 'short', timeStyle: 'medium' })
        .formatToParts(date).map(part => part.type === 'second' ? part.value + '.' + fraction : part.value).join('')
}

async function clearMessages(message = null) {
    const ids = message ? [message.id] : messages.value.map(item => item.id)
    const prompt = message
        ? `Clear the message from ${message.sender} received ${receivedTime(message.received_at)} for everyone?`
        : `Clear ${ids.length} ${ids.length === 1 ? 'message' : 'messages'} for everyone?`
    if (!ids.length || busy.value || !window.confirm(prompt)) return
    busy.value = true
    clearTimeout(timer)
    clearError.value = false
    try {
        await axios.delete(endpoint, { data: { ids }, headers: { Accept: 'application/json' }, timeout: 10000 })
        const removed = new Set(ids)
        messages.value = messages.value.filter(message => !removed.has(message.id))
    } catch (error) {
        if (handleAccessError(error)) return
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
                <p v-if="phoneNumber" class="mb-4">Receiving number <strong dir="ltr">{{ phoneNumber }}</strong>
                    <button type="button" class="button is-small ml-2" @click="copyNumber">Copy number</button>
                </p>
                <button class="button mb-4" type="button" :disabled="busy || accessDenied" @click="refresh()">Refresh</button>
                <button v-if="messages.length" type="button" class="button mb-4 ml-2" :disabled="busy" @click="clearMessages()">Clear inbox</button>
                <p v-if="clearError" role="alert">Couldn’t clear messages. Refresh and try again.</p>
                <p v-if="accessDenied" role="alert">Inbox access is unavailable for this session.</p>
                <p v-else-if="busy && !loaded" role="status">Updating inbox…</p>
                <p v-else-if="failed" role="alert">Couldn’t check for new messages. <span v-if="lastChecked">Last checked at {{ lastChecked }}. </span>Retrying automatically.</p>
                <p v-else-if="!messages.length">No messages yet.</p>
                <article v-for="message in messages" :key="message.id" class="box">
                    <strong>{{ message.sender }}</strong>
                    <time class="ml-2" :datetime="message.received_at">{{ receivedTime(message.received_at) }}</time>
                    <span v-if="newIds.has(message.id)" class="tag is-info is-light ml-2">New</span>
                    <p class="sms-body">{{ message.body }}</p>
                    <button type="button" class="button is-small mt-2" :disabled="busy" @click="clearMessages(message)">Clear message</button>
                </article>
            </section>
        </template>
    </StackLayout>
</template>

<style scoped>
.sms-body { white-space: pre-wrap; overflow-wrap: anywhere; }
</style>
