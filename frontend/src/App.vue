<script>
export default {
  data() {
    return { items: [] }
  },
}
</script>

<template>
  <section>
    <h1>Корзина</h1>
    <p v-if="items.length === 0">Корзина пока пуста.</p>
  </section>
</template>
