package `in`.vertexexam.app.ui

import `in`.vertexexam.app.BuildConfig
import `in`.vertexexam.app.R
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.*
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp

/** A debug control is accessible from Settings only. Debug toolbars never cover student UI. */
internal val LocalUI02DeveloperTools = staticCompositionLocalOf { false }

private val sharedMainPages=setOf(Page.HOME,Page.CENTER,Page.WEAKNESS,Page.HISTORY,Page.PROFILE)
private val contextualDetailPages=setOf(Page.RECOVERY,Page.PRACTICE,Page.RESULT,Page.RESULT_DETAILS,Page.LEADERBOARD)

internal fun isSharedMainPage(page:Page):Boolean=page in sharedMainPages
internal fun isContextualDetailPage(page:Page):Boolean=page in contextualDetailPages

private fun sharedMainTitle(page:Page,locale:String):String=if(locale=="hi") when(page) {
    Page.HOME->"Vertex Exam"
    Page.CENTER->"परीक्षा केंद्र"
    Page.WEAKNESS->"कमजोरी डैशबोर्ड"
    Page.HISTORY->"परिणाम इतिहास"
    Page.PROFILE->"मेरी प्रोफ़ाइल"
    else->page.title
} else when(page) {
    Page.HOME->"Vertex Exam"
    Page.CENTER->L("Test Center")
    Page.WEAKNESS->"Weakness Dashboard"
    Page.HISTORY->"Result History"
    Page.PROFILE->L("My Profile")
    else->page.title
}

private fun contextualDetailTitle(page:Page,locale:String):String=if(locale=="hi") when(page) {
    Page.RECOVERY->"रिकवरी सत्यापन"
    Page.PRACTICE->"स्मार्ट अभ्यास"
    Page.RESULT->"मॉक परिणाम"
    Page.RESULT_DETAILS->"विस्तृत परिणाम"
    Page.LEADERBOARD->"लाइव टेस्ट लीडरबोर्ड"
    else->page.title
} else when(page) {
    Page.RECOVERY->"Recovery Verification"
    Page.PRACTICE->L("Smart Practice")
    Page.RESULT->"Mock Result"
    Page.RESULT_DETAILS->"Detailed Result"
    Page.LEADERBOARD->"Live Test Leaderboard"
    else->page.title
}

private fun contextualDetailBack(page:Page):Page=when(page) {
    Page.RECOVERY,Page.PRACTICE->Page.WEAKNESS
    Page.LEADERBOARD->Page.RESULT
    Page.RESULT_DETAILS->Page.RESULT
    Page.RESULT->Page.HISTORY
    else->Page.HOME
}

@Composable
internal fun SharedMainHeader(page:Page,locale:String,go:(Page)->Unit) {
    if(page==Page.WEAKNESS) {
        Surface(color=Color(0xFF0649B6),shadowElevation=3.dp) {
            BoxWithConstraints(Modifier.fillMaxWidth().heightIn(min=68.dp)
                .padding(horizontal=6.dp,vertical=5.dp)) {
                val compact=maxWidth<390.dp
                IconButton(onClick={go(Page.HOME)},modifier=Modifier.align(Alignment.CenterStart).size(44.dp)) {
                    Icon(Icons.AutoMirrored.Filled.ArrowBack,
                        contentDescription=if(locale=="hi")"होम पर वापस जाएँ" else "Back to Home",
                        tint=Color.White,modifier=Modifier.size(24.dp))
                }
                Box(Modifier.align(Alignment.CenterStart).padding(start=48.dp).width(1.dp).height(40.dp)
                    .background(Color.White.copy(alpha=.72f)))
                Column(Modifier.align(Alignment.CenterStart).fillMaxWidth()
                    .padding(start=60.dp,end=if(compact)82.dp else 110.dp),verticalArrangement=Arrangement.Center) {
                    Text(if(locale=="hi")"कमज़ोरी विश्लेषण डैशबोर्ड" else "Weakness Analysis Dashboard",
                        color=Color.White,fontSize=if(compact)14.sp else 17.sp,fontWeight=FontWeight.ExtraBold,
                        maxLines=1,overflow=TextOverflow.Ellipsis)
                    Text(if(locale=="hi")"Practice According to Weakness" else "Practice According to Weakness",
                        color=Color.White.copy(alpha=.9f),fontSize=if(compact)10.sp else 12.sp,
                        maxLines=1,overflow=TextOverflow.Ellipsis)
                }
                Row(Modifier.align(Alignment.CenterEnd).padding(end=5.dp),
                    verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(2.dp)) {
                    Icon(Icons.Default.TrackChanges,null,tint=Color(0xFFFFD94A),modifier=Modifier.size(if(compact)27.dp else 32.dp))
                    if(!compact)Icon(Icons.Default.BarChart,null,tint=Color(0xFF9ED9FF),modifier=Modifier.size(31.dp))
                }
            }
        }
        return
    }
    Surface(color=MaterialTheme.colorScheme.surface,shadowElevation=2.dp) {
        BoxWithConstraints(Modifier.fillMaxWidth().heightIn(min=64.dp)
            .padding(horizontal=12.dp,vertical=7.dp)) {
            val compact=maxWidth<360.dp
            val logoSize=if(compact)34.dp else 39.dp
            val rightReserve=if(page==Page.HOME)48.dp else 0.dp
            val maxTitleWidth=(maxWidth-logoSize-12.dp-rightReserve).coerceAtLeast(120.dp)
            Row(Modifier.align(Alignment.Center),verticalAlignment=Alignment.CenterVertically,
                horizontalArrangement=Arrangement.spacedBy(8.dp)) {
                Image(painterResource(R.drawable.vertex_brand_symbol),contentDescription=rememberHomeCopy(locale)(R.string.vx_home_logo),
                    modifier=Modifier.size(logoSize))
                Text(sharedMainTitle(page,locale),color=MaterialTheme.colorScheme.onSurface,
                    fontSize=if(compact)16.sp else 18.sp,fontWeight=FontWeight.ExtraBold,
                    maxLines=1,overflow=TextOverflow.Ellipsis,
                    modifier=Modifier.widthIn(max=maxTitleWidth))
            }
            if(page==Page.HOME) IconButton(onClick={go(Page.NOTIFICATIONS)},modifier=Modifier.align(Alignment.CenterEnd)) {
                Icon(Icons.Default.Notifications,contentDescription=rememberHomeCopy(locale)(R.string.vx_home_notifications),
                    tint=MaterialTheme.colorScheme.primary)
            }
        }
    }
}

/** One back-aware centered brand header for nested learning/result destinations. */
@Composable
internal fun ContextualDetailHeader(page:Page,locale:String,go:(Page)->Unit) {
    Surface(color=MaterialTheme.colorScheme.surface,shadowElevation=2.dp) {
        BoxWithConstraints(Modifier.fillMaxWidth().heightIn(min=64.dp)
            .padding(horizontal=8.dp,vertical=7.dp)) {
            val compact=maxWidth<360.dp
            val logoSize=if(compact)30.dp else 35.dp
            val centerWidth=(maxWidth-104.dp).coerceAtLeast(180.dp)
            val maxTitleWidth=(centerWidth-logoSize-8.dp).coerceAtLeast(130.dp)
            IconButton(onClick={go(contextualDetailBack(page))},modifier=Modifier.align(Alignment.CenterStart)) {
                Icon(Icons.AutoMirrored.Filled.ArrowBack,contentDescription=L("Back"),
                    tint=MaterialTheme.colorScheme.onSurface)
            }
            Row(Modifier.align(Alignment.Center).widthIn(max=centerWidth),
                verticalAlignment=Alignment.CenterVertically,
                horizontalArrangement=Arrangement.spacedBy(7.dp)) {
                Image(painterResource(R.drawable.vertex_brand_symbol),contentDescription=rememberHomeCopy(locale)(R.string.vx_home_logo),
                    modifier=Modifier.size(logoSize))
                Text(contextualDetailTitle(page,locale),color=MaterialTheme.colorScheme.onSurface,
                    fontSize=if(compact)14.sp else 17.sp,fontWeight=FontWeight.ExtraBold,
                    maxLines=1,overflow=TextOverflow.Ellipsis,
                    modifier=Modifier.widthIn(max=maxTitleWidth))
            }
        }
    }
}

@Composable
internal fun UI02BottomNavigation(current:Page,locale:String,navigate:(Page)->Unit) {
    val copy = rememberHomeCopy(locale)
    val items=listOf(Page.HOME,Page.CENTER,Page.WEAKNESS,Page.HISTORY,Page.PROFILE)
    val selected=when(current){
        Page.MOCKS,Page.INSTRUCTIONS->Page.CENTER
        Page.CONCEPT,Page.PRACTICE,Page.RECOVERY,Page.REVISION->Page.WEAKNESS
        Page.RESULT,Page.RESULT_DETAILS,Page.LEADERBOARD,Page.ANALYTICS->Page.HISTORY
        Page.EDIT_PROFILE,Page.PLANS,Page.SETTINGS,Page.NOTIFICATIONS->Page.PROFILE
        else->current
    }
    Surface(color=MaterialTheme.colorScheme.surface,shadowElevation=7.dp,
        shape=RoundedCornerShape(topStart=28.dp,topEnd=28.dp)) {
        Row(Modifier.fillMaxWidth().heightIn(min=69.dp).padding(horizontal=8.dp,vertical=6.dp),
            horizontalArrangement=Arrangement.spacedBy(2.dp),verticalAlignment=Alignment.CenterVertically) {
            items.forEach {page->
                val active=selected==page
                Column(Modifier.weight(1f).clip(RoundedCornerShape(18.dp))
                    .clickable(role=Role.Tab,onClick={navigate(page)}).padding(vertical=3.dp),
                    horizontalAlignment=Alignment.CenterHorizontally,verticalArrangement=Arrangement.spacedBy(2.dp)) {
                    Box(Modifier.fillMaxWidth().height(31.dp)
                        .background(if(active)MaterialTheme.colorScheme.primaryContainer else Color.Transparent,RoundedCornerShape(15.dp)),
                        contentAlignment=Alignment.Center) {
                        Icon(when(page) {
                            Page.HOME->Icons.Default.Home
                            Page.CENTER->Icons.AutoMirrored.Filled.Assignment
                            Page.WEAKNESS->Icons.Default.TrackChanges
                            Page.HISTORY->Icons.Default.BarChart
                            else->Icons.Default.PersonOutline
                        },contentDescription=null,tint=if(active)MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.onSurfaceVariant,
                            modifier=Modifier.size(23.dp))
                    }
                     Text(copy(when(page) {
                            Page.HOME -> R.string.vx_home_home
                            Page.CENTER -> R.string.vx_home_tests
                            Page.WEAKNESS -> R.string.vx_home_weakness
                            Page.HISTORY -> R.string.vx_home_results
                            else -> R.string.vx_home_profile
                        }),fontSize=11.sp,
                        fontWeight=if(active)FontWeight.Bold else FontWeight.Medium,
                         color=if(active)MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.onSurfaceVariant,maxLines=1)
                }
            }
        }
    }
}

@Composable
internal fun UI02TopHeader(page:Page,locale:String,exam:String,go:(Page)->Unit,openDevPanel:()->Unit) {
    if(page in setOf(Page.CENTER,Page.MOCKS,Page.INSTRUCTIONS)) {
        UI03ExamHeader(page,locale,go)
        return
    }
    Surface(color=MaterialTheme.colorScheme.surface,shadowElevation=1.dp) {
        Row(Modifier.fillMaxWidth().heightIn(min=62.dp).padding(horizontal=12.dp,vertical=5.dp),
            verticalAlignment=Alignment.CenterVertically,horizontalArrangement=Arrangement.spacedBy(7.dp)) {
            Image(painterResource(R.drawable.vertex_brand_symbol),contentDescription="Vertex Exam",
                modifier=Modifier.size(42.dp))
            Column(Modifier.weight(1f)) {
                Text(page.title,color=MaterialTheme.colorScheme.onSurface,
                    fontSize=19.sp,fontWeight=FontWeight.Bold,maxLines=1,overflow=TextOverflow.Ellipsis)
                if(exam.isNotBlank()) Text(exam,color=MaterialTheme.colorScheme.onSurface.copy(alpha=.66f),
                    fontSize=11.sp,maxLines=1,overflow=TextOverflow.Ellipsis)
            }
            if(vdaeDeveloperToolsEnabled() && page==Page.SETTINGS) {
                IconButton(onClick=openDevPanel) {
                    Icon(Icons.Default.DeveloperMode,contentDescription="Developer preview controls",
                        tint=Color(0xFF475569))
                }
            }
            IconButton(onClick={go(Page.NOTIFICATIONS)}) {
                Icon(Icons.Default.Notifications,contentDescription=L("Notifications"),tint=Color(0xFF075BE8))
            }
            IconButton(onClick={go(Page.SETTINGS)}) {
                Icon(Icons.Default.Settings,contentDescription=L("Settings"),tint=MaterialTheme.colorScheme.onSurface)
            }
        }
    }
}
