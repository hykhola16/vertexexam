package `in`.vertexexam.app.ui

import android.app.Activity
import android.content.Context
import android.content.Intent
import android.net.Uri
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import androidx.hilt.navigation.compose.hiltViewModel
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.android.billingclient.api.*
import com.cashfree.pg.api.CFPaymentGatewayService
import com.cashfree.pg.core.api.CFSession
import com.cashfree.pg.core.api.callback.CFCheckoutResponseCallback
import com.cashfree.pg.core.api.exception.CFException
import com.cashfree.pg.core.api.utils.CFErrorResponse
import com.cashfree.pg.core.api.webcheckout.CFWebCheckoutPayment
import dagger.hilt.android.lifecycle.HiltViewModel
import dagger.hilt.android.qualifiers.ApplicationContext
import `in`.vertexexam.app.data.*
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import org.json.JSONObject
import java.security.MessageDigest
import javax.inject.Inject

private val approvedProducts=listOf("premium_monthly_129","premium_half_yearly","premium_yearly")

/** Convert backend/catalog identifiers into a student-facing plan label. */
internal fun billingPlanDisplayName(raw:String):String {
    val value=raw.trim()
    if(value.isBlank())return "Premium Plan"
    return when(value.lowercase()) {
        "premium_monthly_129","premium_monthly","monthly_premium" -> "Monthly Premium"
        "premium_half_yearly","half_yearly_premium","half-yearly premium" -> "Half-yearly Premium"
        "premium_yearly","yearly_premium","annual_premium" -> "Yearly Premium"
        "village_sponsored","gsm_sponsorship" -> "GSM Sponsored Premium"
        "complimentary_premium","admin_grant" -> "Complimentary Premium"
        else -> if(value.any{it=='_' || it=='-'}) "Premium Plan" else value
    }
}

internal fun billingProviderDisplayName(raw:String):String=when(raw.lowercase()) {
    "google_play"->"Google Play"
    "cashfree"->"Website Payment"
    "admin_grant"->"Admin Premium"
    "gsm_sponsorship"->"GSM Sponsorship"
    else->"Payment provider"
}

internal fun billingStatusDisplayName(raw:String):String=when(raw.lowercase()) {
    "active"->"Active"
    "pending"->"Verification Pending"
    "inactive","expired"->"Expired"
    "revoked"->"Revoked"
    else->"Status updated"
}

/** Play User Choice and purchase verification; premium activation is always verified by Laravel. */
class PlayGateway @Inject constructor(@ApplicationContext context:Context) : PurchasesUpdatedListener {
    private val appContext=context.applicationContext
    private var client:BillingClient?=null
    private var userChoiceEnabled=false
    private var activity:Activity?=null
    var onPurchase:((Purchase)->Unit)?=null
    var onAlternative:((Activity,String,String)->Unit)?=null
    var onError:((String)->Unit)?=null
    var onCatalog:((List<ProductDetails>)->Unit)?=null
    private var connected=false
    fun configure(enableUserChoice:Boolean){
        if(client!=null && userChoiceEnabled==enableUserChoice)return
        client?.endConnection();connected=false;userChoiceEnabled=enableUserChoice
        val builder=BillingClient.newBuilder(appContext).setListener(this)
            .enablePendingPurchases(PendingPurchasesParams.newBuilder().enableOneTimeProducts().build())
            .enableAutoServiceReconnection()
        if(enableUserChoice)builder.enableUserChoiceBilling(UserChoiceBillingListener { details ->
            val product=details.products.firstOrNull()?.id.orEmpty()
            val token=details.externalTransactionToken.orEmpty()
            val owner=activity
            if(owner==null||product !in approvedProducts||token.isBlank())onError?.invoke("Cashfree checkout could not start. Please retry.")
            else onAlternative?.invoke(owner,product,token)
        })
        client=builder.build()
    }
    fun connect(restorePurchases:Boolean=true){
        val billing=client?:run{configure(false);client!!}
        if(billing.isReady){connected=true;loadCatalog();if(restorePurchases)restore();return}
        billing.startConnection(object:BillingClientStateListener {
            override fun onBillingServiceDisconnected(){connected=false;onCatalog?.invoke(emptyList());onError?.invoke("Play connection lost. Retry.")}
            override fun onBillingSetupFinished(result:BillingResult){
                connected=result.responseCode==BillingClient.BillingResponseCode.OK
                if(connected){loadCatalog();if(restorePurchases)restore()}else{onCatalog?.invoke(emptyList());onError?.invoke(result.debugMessage)}
            }
        })
    }
    fun loadCatalog(){
        val billing=client?:return
        if(!billing.isReady)return
        val products=approvedProducts.map { QueryProductDetailsParams.Product.newBuilder()
            .setProductId(it).setProductType(BillingClient.ProductType.SUBS).build() }
        billing.queryProductDetailsAsync(QueryProductDetailsParams.newBuilder().setProductList(products).build()){result,details->
            if(result.responseCode==BillingClient.BillingResponseCode.OK)onCatalog?.invoke(details.productDetailsList)
            else{onCatalog?.invoke(emptyList());onError?.invoke("Play product catalog unavailable: ${result.debugMessage}")}
        }
    }
    fun restore(){
        val billing=client?:run{connect(true);return}
        if(!billing.isReady){connect(true);return}
        billing.queryPurchasesAsync(QueryPurchasesParams.newBuilder().setProductType(BillingClient.ProductType.SUBS).build()){r,purchases->
            if(r.responseCode==BillingClient.BillingResponseCode.OK)purchases.forEach{onPurchase?.invoke(it)}
            else onError?.invoke("Restore purchases unavailable: ${r.debugMessage}")
        }
    }
    fun purchase(activity:Activity,product:ProductDetails,basePlan:String,userId:Long){
        val billing=client?:run{onError?.invoke("Google Play not connected");connect();return}
        if(!billing.isReady){onError?.invoke("Google Play not connected");connect();return}
        val offer=product.subscriptionOfferDetails.orEmpty().firstOrNull {it.basePlanId==basePlan && it.offerId==null}
            ?:product.subscriptionOfferDetails.orEmpty().firstOrNull{it.basePlanId==basePlan}
        if(offer==null){onError?.invoke("This base plan is not available for your Play account.");return}
        val opaque=MessageDigest.getInstance("SHA-256")
            .digest("vx:$userId:in.vertexexam.app".toByteArray(Charsets.UTF_8))
            .joinToString(""){ "%02x".format(it) }
        val param=BillingFlowParams.ProductDetailsParams.newBuilder().setProductDetails(product)
            .setOfferToken(offer.offerToken).build()
        this.activity=activity
        val result=billing.launchBillingFlow(activity,BillingFlowParams.newBuilder()
            .setProductDetailsParamsList(listOf(param)).setObfuscatedAccountId(opaque).build())
        if(result.responseCode!=BillingClient.BillingResponseCode.OK)onError?.invoke(result.debugMessage)
    }
    override fun onPurchasesUpdated(result:BillingResult,purchases:MutableList<Purchase>?){
        if(result.responseCode==BillingClient.BillingResponseCode.OK)purchases.orEmpty().forEach{onPurchase?.invoke(it)}
        else if(result.responseCode!=BillingClient.BillingResponseCode.USER_CANCELED)onError?.invoke(result.debugMessage)
    }
    fun close(){onPurchase=null;onAlternative=null;onError=null;onCatalog=null;client?.endConnection();client=null;activity=null}
}

data class BillingUi(
    val loading:Boolean=false,val submitting:Boolean=false,val message:String?=null,
    val catalogLoading:Boolean=true,
    val plans:List<JSONObject> = emptyList(),val products:Map<String,ProductDetails> = emptyMap(),
    val entitlement:JSONObject=JSONObject(),val history:List<JSONObject> = emptyList(),val cashfreeAndroidEnabled:Boolean=false,
    val pendingCashfreeOrderId:String?=null
)
@HiltViewModel class BillingViewModel @Inject constructor(private val api:ApiClient,private val play:PlayGateway):ViewModel(){
    private val _state=MutableStateFlow(BillingUi())
    val state=_state.asStateFlow()
    private var playInitialized=false
    private var lastCashfreePolicy:Boolean?=null
    private val verifyingTokens=mutableSetOf<String>()
    init{
        play.onCatalog={products->
            val catalog=products.associateBy{it.productId}
            _state.value=_state.value.copy(products=catalog,catalogLoading=false)
        }
        play.onError={_->_state.value=_state.value.copy(message="Google Play billing is temporarily unavailable. Please try again.",submitting=false)}
        play.onAlternative={activity,productId,token->
            viewModelScope.launch {
                try {
                    val plan=_state.value.plans.firstOrNull{it.string("play_product_id")==productId}
                        ?:throw IllegalStateException("Plan unavailable")
                    _state.value=_state.value.copy(submitting=true,message="Preparing secure Cashfree checkout…")
                    val order=api.post("billing/android/cashfree/orders",json("plan" to plan.string("slug"),"external_transaction_token" to token)).dataObj()
                    val orderId=order.string("order_id");val sessionId=order.string("payment_session_id")
                    if(orderId.isBlank()||sessionId.isBlank())throw IllegalStateException("Cashfree order unavailable")
                    CFPaymentGatewayService.getInstance().setCheckoutCallback(object:CFCheckoutResponseCallback {
                        override fun onPaymentVerify(orderID:String) {
                            viewModelScope.launch {
                                try {
                                    _state.value=_state.value.copy(message="Verifying Cashfree payment with server…")
                                    confirmCashfreeOrder(orderID)
                                } catch(_:Exception){_state.value=_state.value.copy(message="Payment is processing. Refresh status shortly.")}
                                finally{_state.value=_state.value.copy(submitting=false)}
                            }
                        }
                        override fun onPaymentFailure(error:CFErrorResponse,orderID:String) {
                            viewModelScope.launch {
                                try {
                                    confirmCashfreeOrder(orderID)
                                }catch(_:Exception){_state.value=_state.value.copy(message="Payment status is still processing. Refresh status shortly.")}
                                finally{_state.value=_state.value.copy(submitting=false)}
                            }
                        }
                    })
                    val environment=if(order.string("environment").equals("production",true))CFSession.Environment.PRODUCTION else CFSession.Environment.SANDBOX
                    val session=CFSession.CFSessionBuilder().setEnvironment(environment).setPaymentSessionID(sessionId).setOrderId(orderId).build()
                    val payment=CFWebCheckoutPayment.CFWebCheckoutPaymentBuilder().setSession(session).build()
                    CFPaymentGatewayService.getInstance().doPayment(activity,payment)
                } catch(_:CFException){_state.value=_state.value.copy(submitting=false,message="Cashfree checkout could not open. Please choose Google Play or retry.")}
                catch(_:Exception){_state.value=_state.value.copy(submitting=false,message="Cashfree checkout is temporarily unavailable. Please retry or choose Google Play.")}
            }
        }
        play.onPurchase=purchaseCallback@{purchase->
            if(purchase.purchaseState==Purchase.PurchaseState.PURCHASED){
                val tokenHash=MessageDigest.getInstance("SHA-256").digest(purchase.purchaseToken.toByteArray()).joinToString(""){"%02x".format(it)}
                if(tokenHash in verifyingTokens)return@purchaseCallback
                verifyingTokens.add(tokenHash)
                viewModelScope.launch{
                    _state.value=_state.value.copy(submitting=true,message="Verifying purchase with server…")
                    try{
                        val product=purchase.products.firstOrNull{it in approvedProducts}
                        if(product==null)throw IllegalStateException("Unrecognized Google Play product")
                        val verified=api.post("billing/google/verify",json("purchase_token" to purchase.purchaseToken,"product_id" to product)).dataObj()
                        val ent=verified.obj("entitlement")
                        if(ent.length()>0)_state.value=_state.value.copy(entitlement=ent)
                        refreshStatus("Purchase verified. Premium refreshed.")
                    }catch(e:Exception){_state.value=_state.value.copy(message="Google Play verification is not confirmed yet. Use Refresh Status to retry.")}
                    finally{verifyingTokens.remove(tokenHash);_state.value=_state.value.copy(submitting=false)}
                }
            } else if(purchase.purchaseState==Purchase.PurchaseState.PENDING){
                _state.value=_state.value.copy(message="Google Play payment pending. No Premium access until purchase completes.")
            }
        }
        refresh()
    }
    fun connect(){play.connect(false)}
    fun restore(){play.restore()}
    fun retryCatalog(){
        _state.value=_state.value.copy(catalogLoading=true,products=emptyMap())
        play.connect(false)
    }
    fun buy(activity:Activity,productId:String,basePlan:String,userId:Long){
        if(_state.value.entitlement.optBoolean("premium",false)) {
            _state.value=_state.value.copy(message="Premium is already active. Manage your subscription in Google Play.")
            return
        }
        val product=_state.value.products[productId]
        if(product==null){_state.value=_state.value.copy(message="Google Play has no eligible price for this plan.");return}
        play.purchase(activity,product,basePlan,userId)
    }
    private suspend fun loadStatus(){
            val p=api.get("billing/plans").dataObj()
            val ent=api.get("billing/entitlement").dataObj()
            val h=api.get("billing/history").dataObj()
            val pendingOrder=api.get("billing/cashfree/pending").dataObj().string("order_id").takeIf{it.isNotBlank()}
            val cashfreeEnabled=p.optBoolean("cashfree_android_enabled",false)
            play.configure(cashfreeEnabled)
            val supportedPlans=p.array("plans").objects().filter { plan ->
                plan.string("play_product_id") in approvedProducts && plan.optBoolean("android_client_supported",true)
            }
            _state.value=_state.value.copy(plans=supportedPlans,entitlement=ent,
                history=h.array("data").objects(),cashfreeAndroidEnabled=cashfreeEnabled,
                pendingCashfreeOrderId=pendingOrder ?: _state.value.pendingCashfreeOrderId,message=null)
            if(!playInitialized || lastCashfreePolicy!=cashfreeEnabled){
                val shouldRestore=!playInitialized
                playInitialized=true;lastCashfreePolicy=cashfreeEnabled;play.connect(shouldRestore)
            }
    }
    private fun refreshStatus(successMessage:String?=null){viewModelScope.launch{
        _state.value=_state.value.copy(loading=true)
        try{loadStatus();if(successMessage!=null)_state.value=_state.value.copy(message=successMessage)}
        catch(_:Exception){_state.value=_state.value.copy(message="Payment was verified, but membership status could not refresh yet. Tap Refresh Status.")}
        finally{_state.value=_state.value.copy(loading=false)}
    }}
    private suspend fun confirmCashfreeOrder(orderId:String){
        _state.value=_state.value.copy(pendingCashfreeOrderId=orderId,message="Verifying Cashfree payment with server…")
        var verified:JSONObject?=null
        for(attempt in 0 until 6){
            verified=api.get("billing/cashfree/orders/${Uri.encode(orderId)}").dataObj()
            if(verified?.string("status")=="paid"||verified?.string("status")=="refunded")break
            if(attempt<5)kotlinx.coroutines.delay(1500)
        }
        val status=verified?.string("status")
        if(status=="paid"){
            val ent=verified?.obj("entitlement")?:JSONObject()
            if(ent.length()>0)_state.value=_state.value.copy(entitlement=ent)
            _state.value=_state.value.copy(pendingCashfreeOrderId=null)
            refreshStatus("Payment verified. Premium refreshed.")
        }else if(status=="refunded"){
            _state.value=_state.value.copy(pendingCashfreeOrderId=null,message="Cashfree reports this payment as refunded.")
        }else _state.value=_state.value.copy(message="Cashfree confirmation is still pending. Tap Refresh Status to retry.")
    }
    fun refresh(){viewModelScope.launch{
        _state.value=_state.value.copy(loading=true)
        try{
            loadStatus()
            _state.value.pendingCashfreeOrderId?.let{confirmCashfreeOrder(it)}
        }catch(_:Exception){_state.value=_state.value.copy(message="Billing status is temporarily unavailable. Please refresh and try again.",catalogLoading=false)}
        finally{_state.value=_state.value.copy(loading=false)}
    }}
    override fun onCleared(){super.onCleared();play.close()}
}

@Composable internal fun BillingScreen(vm:BillingViewModel=hiltViewModel()) {
    val state by vm.state.collectAsState()
    val ctx=LocalContext.current
    val activity=ctx as? Activity
    ScrollPage {
        Hero(L("Plans & Billing"),if(state.cashfreeAndroidEnabled)"Choose Cashfree or Google Play · Verified Premium" else "Google Play Subscriptions · Verified Premium",`in`.vertexexam.app.R.drawable.feature_analytics)
        state.message?.let{Panel("Billing Status"){Text(it,color=textInk)}}
        Panel("Your Membership") {
            val active=state.entitlement.optBoolean("premium",false)
            Badge(if(active)"Premium Active" else "Free Plan",if(active)green else orange)
            Text(if(active)"Premium enabled on Android and Student Website." else "No verified Premium purchase linked to this account.",color=textInk)
            if(active)Text("Your Premium membership is active. Manage changes in Google Play.",color=inkMuted)
            state.entitlement.string("expires_at").takeIf{it.isNotBlank()}?.let{Text("Valid until ${displayDateTime(it)}",color=inkMuted)}
            Outline("Refresh Status",!state.loading){vm.refresh()}
        }
        val active=state.entitlement.optBoolean("premium",false)
        if(active) {
            val source=state.entitlement.array("sources").objects().maxByOrNull { it.string("expires_at") }
            val sourcePlan=source?.string("plan").orEmpty()
            val catalogName=state.plans.firstOrNull{it.string("slug")==sourcePlan}?.string("name").orEmpty()
            Panel("Current Membership") {
                Text(billingPlanDisplayName(catalogName.ifBlank{sourcePlan}),color=textInk)
                state.entitlement.string("expires_at").takeIf{it.isNotBlank()}?.let{
                    Text("Valid until ${displayDateTime(it)}",color=inkMuted)
                }
                Text("Manage or cancel your subscription in Google Play.",color=inkMuted)
            }
        } else state.plans.forEach{plan->
            val product=state.products[plan.string("play_product_id")]
            val base=plan.string("play_base_plan_id")
            val eligible=product?.subscriptionOfferDetails.orEmpty().firstOrNull{it.basePlanId==base && it.offerId==null}
                ?:product?.subscriptionOfferDetails.orEmpty()?.firstOrNull{it.basePlanId==base}
            val phases=eligible?.pricingPhases?.pricingPhaseList.orEmpty()
            val price=phases.lastOrNull()?.formattedPrice
            val intro=phases.firstOrNull()?.takeIf{phases.size>1}?.formattedPrice
            Panel(billingPlanDisplayName(plan.string("name").ifBlank{plan.string("slug")})) {
                if(price==null){
                    Text(L(if(state.catalogLoading)UiTextKey.BILLING_CHECKING_PAYMENT_OPTIONS else UiTextKey.BILLING_PAYMENT_OPTIONS_RETRY),color=if(state.catalogLoading)inkMuted else orange)
                    if(!state.catalogLoading)Outline(L("Retry"),!state.submitting){vm.retryCatalog()}
                } else Text(price,color=textInk)
                if(intro!=null)Text("Introductory phase: $intro; regular price: $price",color=inkMuted)
                if(state.cashfreeAndroidEnabled){
                    Text(L(UiTextKey.BILLING_CASHFREE_NO_AUTO_DEBIT),color=textInk)
                    Text(L(UiTextKey.BILLING_CASHFREE_METHODS),color=inkMuted)
                    Text(L(UiTextKey.BILLING_PLAY_AUTO_RENEWS),color=inkMuted)
                } else Text(L(UiTextKey.BILLING_PLAY_AUTO_RENEWS),color=inkMuted)
                if(price!=null)Primary(L(UiTextKey.BILLING_UNLOCK_PREMIUM),!state.submitting && activity!=null){
                    val userInfo=state.entitlement.obj("account")
                    val accountId=userInfo.long("id")
                    if(accountId>0L)vm.buy(activity!!,plan.string("play_product_id"),base,accountId)
                    else vm.refresh()
                }
            }
        }
        Panel("Restore & History") {
            Outline("Restore Google Play Purchases",!state.submitting){vm.restore()}
            Outline("Manage / Cancel in Google Play"){
                val uri=Uri.parse("https://play.google.com/store/account/subscriptions?package=in.vertexexam.app")
                ctx.startActivity(Intent(Intent.ACTION_VIEW,uri))
            }
            if(state.history.isEmpty())Text("No verified purchase history yet.",color=inkMuted)
            state.history.forEach{h->Text("${billingPlanDisplayName(h.string("plan_name"))} · ${billingProviderDisplayName(h.string("provider"))} · ${billingStatusDisplayName(h.string("status"))}",color=textInk)}
        }
    }
}
