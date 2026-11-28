<script setup>
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import StudentFormalReportView from '@/views/academy/assessment/StudentFormalReportView.vue'

const route = useRoute()
const userData = useCookie('userData')
const currentUser = computed(() => userData.value || {})

// Prioritize student ID from route query/params or logged-in student
const studentId = computed(() => {
  return route.query.student_id || route.params.id || currentUser.value?.admin_student_id || 1
})
</script>

<template>
  <StudentFormalReportView :student-id="studentId" />
</template>
