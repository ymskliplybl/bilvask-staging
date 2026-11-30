// SOURCE EXCERPT, NOT STANDALONE. Original path: worker.mjs
// Original source line 26
const paymentOptions=async env=>{const quickpayVault=await quickpaySettings(new CloudflareStore(env.DB),env),keys=quickpayVault.read();return {onCaptured:createCustomerEmail(new CloudflareStore(env.DB),await emailOptions(env)).captured,quickpayVault,quickpayKey:keys.apiKey,quickpayPrivateKey:keys.privateKey,liveApproved:env.PAYMENTS_LIVE_APPROVED==='true',stripeVault:{read:()=>({secretKey:env.STRIPE_SECRET_KEY||'',webhookSecret:env.STRIPE_WEBHOOK_SECRET||''})}};};
// Original source line 44
  ctx.waitUntil(createPayments(canonicalStore(new CloudflareStore(env.DB)),await paymentOptions(env)).tick('https://app.example.invalid'));
