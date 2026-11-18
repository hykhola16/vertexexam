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

/** Google Play purchases only; premium activation is always verified by Laravel. */
class PlayGateway @Inject constructor(@ApplicationContext context:Context) : PurchasesUpdatedListener {
    private val client:BillingClient=BillingClient.newBuilder(context)
        .setListener(this).enablePendingPurchases(PendingPurchasesParams.newBuilder().enableOneTimeProducts().build())
        .enableAutoServiceReconnection().build()
    var onPurchase:((Purchase)->Unit)?=null
    var onError:((String)->Unit)?=null
    var onCatalog:((List<ProductDetails>)->Unit)?=null
    private var connected=false
    fun connect(){
        if(client.isReady){connected=true;loadCatalog();restore();return}
        client.startConnection(object:BillingClientStateListener {
            override fun onBillingServiceDisconnected(){connected=false;onError?.invoke("Play connection lost. Retry.")}
            override fun onBillingSetupFinished(result:BillingResult){
                connected=result.responseCode==BillingClient.BillingResponseCode.OK
                if(connected){loadCatalog();restore()}else onError?.invoke(result.debugMessage)
            }
        })
    }
    fun loadCatalog(){
        if(!client.isReady)return
        val products=approvedProducts.map { QueryProductDetailsParams.Product.newBuilder()
            .setProductId(it).setProductType(BillingClient.ProductType.SUBS).build() }
        client.queryProductDetailsAsync(QueryProductDetailsParams.newBuilder().setProductList(products).build()){result,details->
            if(result.responseCode==BillingClient.BillingResponseCode.OK)onCatalog?.invoke(details.productDetailsList)
            else onError?.invoke("Play product catalog unavailable: ${result.debugMessage}")
        }
    }
    fun restore(){
        if(!client.isReady){connect();return}
        client.queryPurchasesAsync(QueryPurchasesParams.newBuilder().setProductType(BillingClient.ProductType.SUBS).build()){r,purchases->
            if(r.responseCode==BillingClient.BillingResponseCode.OK)purchases.forEach{onPurchase?.invoke(it)}
            else onError?.invoke("Restore purchases unavailable: ${r.debugMessage}")
        }
    }
    fun purchase(activity:Activity,product:ProductDetails,basePlan:String,userId:Long){
        if(!client.isReady){onError?.invoke("Google Play not connected");connect();return}
        val offer=product.subscriptionOfferDetails.orEmpty().firstOrNull {it.basePlanId==basePlan && it.offerId==null}
            ?:product.subscriptionOfferDetails.orEmpty().firstOrNull{it.basePlanId==basePlan}
        if(offer==null){onError?.invoke("This base plan is not available for your Play account.");return}
        val opaque=MessageDigest.getInstance("SHA-256")
            .digest("vx:$userId:in.vertexexam.app".toByteArray(Charsets.UTF_8))
            .joinToString(""){ "%02x".format(it) }
        val param=BillingFlowParams.ProductDetailsParams.newBuilder().setProductDetails(product)
            .setOfferToken(offer.offerToken).build()
        val result=client.launchBillingFlow(activity,BillingFlowParams.newBuilder()
            .setProductDetailsParamsList(listOf(param)).setObfuscatedAccountId(opaque).build())
        if(result.responseCode!=BillingClient.BillingResponseCode.OK)onError?.invoke(result.debugMessage)
    }
    override fun onPurchasesUpdated(result:BillingResult,purchases:MutableList<Purchase>?){
        if(result.responseCode==BillingClient.BillingResponseCode.OK)purchases.orEmpty().forEach{onPurchase?.invoke(it)}
        else if(result.responseCode!=BillingClient.BillingResponseCode.USER_CANCELED)onError?.invoke(result.debugMessage)
    }
    fun close(){onPurchase=null;onError=null;onCatalog=null;client.endConnection()}
}

data class BillingUi(
    val loading:Boolean=false,val submitting:Boolean=false,val message:String?=null,
    val plans:List<JSONObject> = emptyList(),val products:Map<String,ProductDetails> = emptyMap(),
    val entitlement:JSONObject=JSONObject(),val history:List<JSONObject> = emptyList()
)
@HiltViewModel class BillingViewModel @Inject constructor(private val api:ApiClient,private val play:PlayGateway):ViewModel(){
    private val _state=MutableStateFlow(BillingUi())
    val state=_state.asStateFlow()
    init{
        play.onCatalog={products->_state.value=_state.value.copy(products=products.associateBy{it.productId})}
        play.onError={_->_state.value=_state.value.copy(message="Google Play billing is temporarily unavailable. Please try again.",submitting=false)}
        play.onPurchase={purchase->
            if(purchase.purchaseState==Purchase.PurchaseState.PURCHASED){
                viewModelScope.launch{
                    _state.value=_state.value.copy(submitting=true,message="Verifying purchase with server…")
                    try{
                        val product=purchase.products.firstOrNull{it in approvedProducts}
                        if(product==null)throw IllegalStateException("Unrecognized Google Play product")
                        api.post("billing/google/verify",json("purchase_token" to purchase.purchaseToken,"product_id" to product))
                        _state.value=_state.value.copy(message="Purchase verified. Premium refreshed.")
                        refresh()
                    }catch(_:Exception){_state.value=_state.value.copy(message="Purchase verification is still pending. Please refresh after a moment.")}
                    finally{_state.value=_state.value.copy(submitting=false)}
                }
            } else if(purchase.purchaseState==Purchase.PurchaseState.PENDING){
                _state.value=_state.value.copy(message="Google Play payment pending. No Premium access until purchase completes.")
            }
        }
        refresh()
    }
    fun connect(){play.connect()}
    fun restore(){play.restore()}
    fun buy(activity:Activity,productId:String,basePlan:String,userId:Long){
        if(_state.value.entitlement.optBoolean("premium",false)) {
            _state.value=_state.value.copy(message="Premium is already active. Manage your subscription in Google Play.")
            return
        }
        val product=_state.value.products[productId]
        if(product==null){_state.value=_state.value.copy(message="Google Play has no eligible price for this plan.");return}
        play.purchase(activity,product,basePlan,userId)
    }
    fun refresh(){viewModelScope.launch{
        _state.value=_state.value.copy(loading=true)
        try{
            val p=api.get("billing/plans").dataObj()
            val ent=api.get("billing/entitlement").dataObj()
            val h=api.get("billing/history").dataObj()
            val supportedPlans=p.array("plans").objects().filter { plan ->
                plan.string("play_product_id") in approvedProducts && plan.optBoolean("android_client_supported",true)
            }
            _state.value=_state.value.copy(plans=supportedPlans,entitlement=ent,
                history=h.array("data").objects(),message=null)
        }catch(_:Exception){_state.value=_state.value.copy(message="Billing status is temporarily unavailable. Please refresh and try again.")}
        finally{_state.value=_state.value.copy(loading=false)}
    }}
    override fun onCleared(){super.onCleared();play.close()}
}

@Composable internal fun BillingScreen(vm:BillingViewModel=hiltViewModel()) {
    val state by vm.state.collectAsState()
    val ctx=LocalContext.current
    val activity=ctx as? Activity
    LaunchedEffect(Unit){vm.connect()}
    ScrollPage {
        Hero("Plans & Billing","Google Play Subscriptions · Verified Premium",`in`.vertexexam.app.R.drawable.feature_analytics)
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
                Text(price ?: "Price available only via Google Play",color=textInk)
                if(intro!=null)Text("Introductory phase: $intro; regular price: $price",color=inkMuted)
                Text("Google Play billing cycle",color=inkMuted)
                Primary("Subscribe with Google Play",!state.submitting && activity!=null && price!=null){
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
