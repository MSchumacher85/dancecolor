<script>
const money = new Intl.NumberFormat('ru-RU', {
  style: 'currency',
  currency: 'RUB',
  minimumFractionDigits: 0,
  maximumFractionDigits: 2,
})

const promoMessages = {
  unknown: 'Промокод не найден.',
  not_started: 'Промокод ещё не действует.',
  expired: 'Срок действия промокода истёк.',
  no_available_items: 'Для промокода нужны доступные товары.',
}

export default {
  props: {
    catalogUrl: { type: String, default: '/?r=api/cart/catalog' },
    calculateUrl: { type: String, default: '/?r=api/cart/calculate' },
  },
  data() {
    return {
      products: [],
      items: [],
      loadingCatalog: true,
      catalogError: '',
      calculating: false,
      error: '',
      isRegistered: false,
      promoCode: '',
      delivery: 'standard',
      result: null,
    }
  },
  computed: {
    units() {
      return this.items.reduce((sum, item) => sum + item.quantity, 0)
    },
    totalsByProduct() {
      return Object.fromEntries((this.result?.items ?? []).map((item) => [item.productId, item]))
    },
    promoMessage() {
      const promo = this.result?.promo
      if (!promo || promo.status === 'none') return ''
      if (promo.status === 'applied') return `${promo.code} применён. Скидка ${promo.discountPercent}%.`
      if (promo.status === 'minimum_not_met') {
        return `Для промокода нужно набрать товары на ${this.formatMoney(promo.minimumAmount)}.`
      }
      return promoMessages[promo.status] ?? ''
    },
  },
  mounted() {
    this.loadCatalog()
  },
  methods: {
    async loadCatalog() {
      this.loadingCatalog = true
      this.catalogError = ''
      try {
        const { products } = await this.request(this.catalogUrl)
        this.products = products
      } catch (error) {
        this.catalogError = error.message || 'Не удалось загрузить каталог.'
      } finally {
        this.loadingCatalog = false
      }
    },
    formatMoney(value) {
      return money.format(value)
    },
    clearResult() {
      this.result = null
      this.error = ''
    },
    add(product) {
      if (this.units >= 100) return
      const item = this.items.find((item) => item.id === product.id)
      if (item) {
        item.quantity++
      } else {
        this.items.push({ ...product, quantity: 1 })
      }
      this.clearResult()
    },
    remove(item) {
      if (item.quantity > 1) {
        item.quantity--
      } else {
        this.items = this.items.filter((entry) => entry.id !== item.id)
      }
      this.clearResult()
    },
    async request(url, options) {
      const response = await fetch(url, options)
      const data = await response.json().catch(() => null)
      if (!response.ok || !data) {
        throw new Error(response.status < 500 && data?.message ? data.message : 'Сервис временно недоступен.')
      }
      return data
    },
    async calculate() {
      this.calculating = true
      this.clearResult()
      try {
        this.result = await this.request(this.calculateUrl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            items: this.items.map(({ id, quantity }) => ({ productId: id, quantity })),
            isRegistered: this.isRegistered,
            delivery: this.delivery,
            promoCode: this.promoCode,
          }),
        })
      } catch (error) {
        this.error = error.message || 'Не удалось рассчитать корзину.'
      } finally {
        this.calculating = false
      }
    },
  },
}
</script>

<template>
  <div class="cart-demo" lang="ru">
    <h1>Корзина</h1>
    <div class="cart-columns">
      <section aria-labelledby="catalog-title">
        <h2 id="catalog-title">Каталог</h2>
        <p v-if="loadingCatalog" role="status">Загружаем товары…</p>
        <div v-else-if="catalogError">
          <p role="alert">{{ catalogError }}</p>
          <button type="button" class="cart-button secondary" @click="loadCatalog">Повторить</button>
        </div>
        <p v-else-if="!products.length">Сейчас нет доступных товаров.</p>
        <ul v-else class="product-list">
          <li v-for="product in products" :key="product.id" class="product">
            <div>
              <h3>{{ product.name }}</h3>
              <p class="muted">{{ product.sellerName }}</p>
              <p>
                <s v-if="product.categoryDiscountPercent">{{ formatMoney(product.price) }}</s>
                <strong>{{ formatMoney(product.price * (100 - product.categoryDiscountPercent) / 100) }}</strong>
              </p>
            </div>
            <button type="button" class="cart-button secondary" :disabled="calculating || units >= 100"
                    :aria-label="`Добавить: ${product.name}`" @click="add(product)">
              Добавить
            </button>
          </li>
        </ul>
      </section>

      <section class="summary" aria-labelledby="summary-title">
        <h2 id="summary-title">Ваш заказ</h2>
        <p v-if="!items.length">Добавьте товары из каталога.</p>
        <template v-else>
          <ul class="product-list">
            <li v-for="item in items" :key="item.id" class="cart-item">
              <div>
                <strong>{{ item.name }}</strong>
                <p v-if="totalsByProduct[item.id]?.available === false" class="issue">Товар больше недоступен.</p>
                <p v-else-if="totalsByProduct[item.id]" class="line-total">{{ formatMoney(totalsByProduct[item.id].total) }}</p>
              </div>
              <div class="quantity">
                <button type="button" :disabled="calculating" :aria-label="`Уменьшить количество: ${item.name}`"
                        @click="remove(item)">−</button>
                <span>{{ item.quantity }}</span>
                <button type="button" :disabled="calculating || units >= 100" :aria-label="`Увеличить количество: ${item.name}`"
                        @click="add(item)">+</button>
              </div>
            </li>
          </ul>
          <p v-if="units >= 100" class="muted">В корзине максимум 100 единиц товара.</p>
          <form @submit.prevent="calculate">
            <fieldset :disabled="calculating">
              <legend class="visually-hidden">Параметры расчёта</legend>
              <label class="registered">
                <input v-model="isRegistered" type="checkbox" @change="clearResult">
                Зарегистрированный покупатель (скидка 5%)
              </label>
              <label>
                Доставка
                <select v-model="delivery" @change="clearResult">
                  <option value="standard">Обычная</option>
                  <option value="express">Экспресс</option>
                </select>
              </label>
              <label>
                Промокод
                <input v-model="promoCode" type="text" maxlength="64" @input="clearResult">
              </label>
              <button type="submit" class="cart-button">{{ calculating ? 'Рассчитываем…' : 'Рассчитать' }}</button>
            </fieldset>
          </form>

          <p v-if="error" class="issue" role="alert">{{ error }}</p>
          <div v-if="result" class="calculation" aria-live="polite">
            <p v-if="promoMessage">{{ promoMessage }}</p>
            <ul v-if="result.issues.length" class="issues">
              <li v-for="issue in result.issues" :key="`${issue.code}-${issue.productId ?? issue.sellerId}`">
                <template v-if="issue.sellerId">{{ result.payments.find((payment) => payment.sellerId === issue.sellerId)?.sellerName }}. </template>
                <template v-else>{{ totalsByProduct[issue.productId]?.name }}. </template>
                {{ issue.message }}
              </li>
            </ul>
            <dl class="amounts">
              <div><dt>Товары</dt><dd>{{ formatMoney(result.goodsTotal) }}</dd></div>
              <div v-if="result.delivery.cost !== null">
                <dt>Доставка</dt>
                <dd>{{ result.delivery.free ? 'Бесплатно' : formatMoney(result.delivery.cost) }}</dd>
              </div>
              <div v-if="result.gift"><dt>Подарок</dt><dd>{{ result.gift.name }}</dd></div>
              <div v-if="result.canCheckout" class="grand-total">
                <dt>К оплате</dt><dd>{{ formatMoney(result.total) }}</dd>
              </div>
            </dl>
            <template v-if="result.canCheckout">
              <h3>Платежи продавцам</h3>
              <dl class="amounts">
                <div v-for="payment in result.payments" :key="payment.sellerId">
                  <dt>{{ payment.sellerName }}</dt><dd>{{ formatMoney(payment.total) }}</dd>
                </div>
              </dl>
            </template>
          </div>
        </template>
      </section>
    </div>
  </div>
</template>

<style scoped>
.cart-demo {
  max-width: 62rem;
  margin: 0 auto;
  padding: 1.5rem 0 3rem;
  color: #172a22;
  overflow-wrap: anywhere;
}

.cart-demo h1 { margin-bottom: 1.5rem; font-size: clamp(2.2rem, 5vw, 3.5rem); font-weight: 750; }
.cart-demo h2 { margin: 0 0 1rem; font-size: 1.4rem; }
.cart-demo h3 { margin: 0; font-size: 1rem; }
.cart-columns { display: grid; grid-template-columns: minmax(0, 1fr) minmax(19rem, .8fr); gap: 1.5rem; align-items: start; }
.product-list { display: grid; gap: .65rem; margin: 0; padding: 0; list-style: none; }
.product, .cart-item { display: flex; justify-content: space-between; align-items: center; gap: 1rem; }
.product { border: 1px solid #d6e0d9; border-radius: .75rem; padding: .85rem 1rem; background: #fff; }
.product p, .cart-item p { margin: .25rem 0 0; }
.product s { margin-right: .4rem; color: #52635c; }
.muted { color: #52635c; }
.summary { background: #f1f6f2; border-radius: 1rem; padding: 1.25rem; }
.cart-item { padding: .35rem 0; }
.quantity { display: flex; align-items: center; gap: .5rem; }
.cart-button, .quantity button {
  border: 1px solid #20573e;
  border-radius: .5rem;
  padding: .45rem .75rem;
  background: #20573e;
  color: white;
  font: inherit;
}
.cart-button.secondary, .quantity button { color: #173c2b; background: #fff; }
.quantity button { padding: .2rem .55rem; }
button:disabled { opacity: .55; cursor: default; }
.summary fieldset { display: grid; gap: .75rem; margin: 1rem 0 0; }
.summary .visually-hidden { position: absolute; width: 1px; height: 1px; clip-path: inset(50%); overflow: hidden; }
.summary label { display: grid; gap: .3rem; }
.summary .registered { display: flex; gap: .5rem; align-items: baseline; }
.summary input[type="text"], .summary select {
  border: 1px solid #9cad9f;
  border-radius: .4rem;
  min-width: 0;
  padding: .45rem;
  background: white;
  color: inherit;
  font: inherit;
}
.issue, .issues { color: #8d2b24; }
.calculation { border-top: 1px solid #c8d6cb; margin-top: 1rem; padding-top: 1rem; }
.amounts { margin: .5rem 0; }
.amounts div { display: flex; gap: .75rem; justify-content: space-between; }
.amounts dd { margin: 0; text-align: right; }
.grand-total { font-size: 1.15rem; font-weight: 750; }

@media (max-width: 720px) {
  .cart-columns { grid-template-columns: minmax(0, 1fr); }
}
</style>
