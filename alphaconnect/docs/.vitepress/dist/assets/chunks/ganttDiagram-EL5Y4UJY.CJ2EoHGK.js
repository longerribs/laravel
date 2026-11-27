import{aV as Se,aW as Ce,g as Me,s as Ee,q as Ie,p as Ye,a as Ae,b as Fe,_ as u,c as lt,j as Tt,d as $e,aZ as X,l as st,k as Le,o as Oe,r as We,z as Ve}from"../app.BCyR5B7y.js";import{t as Ne,l as Pe,h as ze,a as Kt,c as Jt,d as Re,e as He,g as Be,i as Ge,j as je,k as Xe,m as Ue,n as te,p as ee,q as re,s as ne,r as ie}from"./d3-scale.BkpTJ_4g.js";import"./framework.qENJAizb.js";import"./theme.5fE141ZT.js";function bt(t,e){return t==null||e==null?NaN:t<e?-1:t>e?1:t>=e?0:NaN}function qe(t,e){return t==null||e==null?NaN:e<t?-1:e>t?1:e>=t?0:NaN}function fe(t){let e,r,n;t.length!==2?(e=bt,r=(k,h)=>bt(t(k),h),n=(k,h)=>t(k)-h):(e=t===bt||t===qe?t:Ze,r=t,n=t);function i(k,h,_=0,T=k.length){if(_<T){if(e(h,h)!==0)return T;do{const M=_+T>>>1;r(k[M],h)<0?_=M+1:T=M}while(_<T)}return _}function o(k,h,_=0,T=k.length){if(_<T){if(e(h,h)!==0)return T;do{const M=_+T>>>1;r(k[M],h)<=0?_=M+1:T=M}while(_<T)}return _}function d(k,h,_=0,T=k.length){const M=i(k,h,_,T-1);return M>_&&n(k[M-1],h)>-n(k[M],h)?M-1:M}return{left:i,center:d,right:o}}function Ze(){return 0}function Qe(t){return t===null?NaN:+t}fe(bt);fe(Qe).center;function Ke(t,e){let r;if(e===void 0)for(const n of t)n!=null&&(r<n||r===void 0&&n>=n)&&(r=n);else{let n=-1;for(let i of t)(i=e(i,++n,t))!=null&&(r<i||r===void 0&&i>=i)&&(r=i)}return r}function Je(t,e){let r;if(e===void 0)for(const n of t)n!=null&&(r>n||r===void 0&&n>=n)&&(r=n);else{let n=-1;for(let i of t)(i=e(i,++n,t))!=null&&(r>i||r===void 0&&i>=i)&&(r=i)}return r}function tr(t){return t}var wt=1,Yt=2,Lt=3,xt=4,se=1e-6;function er(t){return"translate("+t+",0)"}function rr(t){return"translate(0,"+t+")"}function nr(t){return e=>+t(e)}function ir(t,e){return e=Math.max(0,t.bandwidth()-e*2)/2,t.round()&&(e=Math.round(e)),r=>+t(r)+e}function sr(){return!this.__axis}function he(t,e){var r=[],n=null,i=null,o=6,d=6,k=3,h=typeof window<"u"&&window.devicePixelRatio>1?0:.5,_=t===wt||t===xt?-1:1,T=t===xt||t===Yt?"x":"y",M=t===wt||t===Lt?er:rr;function S(D){var N=n??(e.ticks?e.ticks.apply(e,r):e.domain()),O=i??(e.tickFormat?e.tickFormat.apply(e,r):tr),C=Math.max(o,0)+k,P=e.range(),U=+P[0]+h,z=+P[P.length-1]+h,G=(e.bandwidth?ir:nr)(e.copy(),h),H=D.selection?D.selection():D,E=H.selectAll(".domain").data([null]),p=H.selectAll(".tick").data(N,e).order(),y=p.exit(),L=p.enter().append("g").attr("class","tick"),g=p.select("line"),w=p.select("text");E=E.merge(E.enter().insert("path",".tick").attr("class","domain").attr("stroke","currentColor")),p=p.merge(L),g=g.merge(L.append("line").attr("stroke","currentColor").attr(T+"2",_*o)),w=w.merge(L.append("text").attr("fill","currentColor").attr(T,_*C).attr("dy",t===wt?"0em":t===Lt?"0.71em":"0.32em")),D!==H&&(E=E.transition(D),p=p.transition(D),g=g.transition(D),w=w.transition(D),y=y.transition(D).attr("opacity",se).attr("transform",function(x){return isFinite(x=G(x))?M(x+h):this.getAttribute("transform")}),L.attr("opacity",se).attr("transform",function(x){var b=this.parentNode.__axis;return M((b&&isFinite(b=b(x))?b:G(x))+h)})),y.remove(),E.attr("d",t===xt||t===Yt?d?"M"+_*d+","+U+"H"+h+"V"+z+"H"+_*d:"M"+h+","+U+"V"+z:d?"M"+U+","+_*d+"V"+h+"H"+z+"V"+_*d:"M"+U+","+h+"H"+z),p.attr("opacity",1).attr("transform",function(x){return M(G(x)+h)}),g.attr(T+"2",_*o),w.attr(T,_*C).text(O),H.filter(sr).attr("fill","none").attr("font-size",10).attr("font-family","sans-serif").attr("text-anchor",t===Yt?"start":t===xt?"end":"middle"),H.each(function(){this.__axis=G})}return S.scale=function(D){return arguments.length?(e=D,S):e},S.ticks=function(){return r=Array.from(arguments),S},S.tickArguments=function(D){return arguments.length?(r=D==null?[]:Array.from(D),S):r.slice()},S.tickValues=function(D){return arguments.length?(n=D==null?null:Array.from(D),S):n&&n.slice()},S.tickFormat=function(D){return arguments.length?(i=D,S):i},S.tickSize=function(D){return arguments.length?(o=d=+D,S):o},S.tickSizeInner=function(D){return arguments.length?(o=+D,S):o},S.tickSizeOuter=function(D){return arguments.length?(d=+D,S):d},S.tickPadding=function(D){return arguments.length?(k=+D,S):k},S.offset=function(D){return arguments.length?(h=+D,S):h},S}function ar(t){return he(wt,t)}function or(t){return he(Lt,t)}var At="day",cr="week",lr="year",ur="YYYY-MM-DDTHH:mm:ssZ",dr="isoweek";const fr=function(t,e,r){var n=function(h,_){var T=(_?r.utc:r)().year(h).startOf(lr),M=4-T.isoWeekday();return T.isoWeekday()>4&&(M+=7),T.add(M,At)},i=function(h){return h.add(4-h.isoWeekday(),At)},o=e.prototype;o.isoWeekYear=function(){var k=i(this);return k.year()},o.isoWeek=function(k){if(!this.$utils().u(k))return this.add((k-this.isoWeek())*7,At);var h=i(this),_=n(this.isoWeekYear(),this.$u);return h.diff(_,cr)+1},o.isoWeekday=function(k){return this.$utils().u(k)?this.day()||7:this.day(this.day()%7?k:k-7)};var d=o.startOf;o.startOf=function(k,h){var _=this.$utils(),T=_.u(h)?!0:h,M=_.p(k);return M===dr?T?this.date(this.date()-(this.isoWeekday()-1)).startOf("day"):this.date(this.date()-1-(this.isoWeekday()-1)+7).endOf("day"):d.bind(this)(k,h)}};var hr=function(e){return e.replace(/(\[[^\]]+])|(MMMM|MM|DD|dddd)/g,function(r,n,i){return n||i.slice(1)})},mr={LTS:"h:mm:ss A",LT:"h:mm A",L:"MM/DD/YYYY",LL:"MMMM D, YYYY",LLL:"MMMM D, YYYY h:mm A",LLLL:"dddd, MMMM D, YYYY h:mm A"},kr=function(e,r){return e.replace(/(\[[^\]]+])|(LTS?|l{1,4}|L{1,4})/g,function(n,i,o){var d=o&&o.toUpperCase();return i||r[o]||mr[o]||hr(r[d])})},yr=/(\[[^[]*\])|([-_:/.,()\s]+)|(A|a|Q|YYYY|YY?|ww?|MM?M?M?|Do|DD?|hh?|HH?|mm?|ss?|S{1,3}|z|ZZ?)/g,ae=/\d/,kt=/\d\d/,gr=/\d{3}/,vr=/\d{4}/,J=/\d\d?/,pr=/[+-]?\d+/,Tr=/[+-]\d\d:?(\d\d)?|Z/,yt=/\d*[^-_:/,()\s\d]+/,nt={},me=function(e){return e=+e,e+(e>68?1900:2e3)};function xr(t){if(!t||t==="Z")return 0;var e=t.match(/([+-]|\d\d)/g),r=+(e[1]*60)+(+e[2]||0);return r===0?0:e[0]==="+"?-r:r}var q=function(e){return function(r){this[e]=+r}},oe=[Tr,function(t){var e=this.zone||(this.zone={});e.offset=xr(t)}],Ft=function(e){var r=nt[e];return r&&(r.indexOf?r:r.s.concat(r.f))},ce=function(e,r){var n,i=nt,o=i.meridiem;if(!o)n=e===(r?"pm":"PM");else for(var d=1;d<=24;d+=1)if(e.indexOf(o(d,0,r))>-1){n=d>12;break}return n},br={A:[yt,function(t){this.afternoon=ce(t,!1)}],a:[yt,function(t){this.afternoon=ce(t,!0)}],Q:[ae,function(t){this.month=(t-1)*3+1}],S:[ae,function(t){this.milliseconds=+t*100}],SS:[kt,function(t){this.milliseconds=+t*10}],SSS:[gr,function(t){this.milliseconds=+t}],s:[J,q("seconds")],ss:[J,q("seconds")],m:[J,q("minutes")],mm:[J,q("minutes")],H:[J,q("hours")],h:[J,q("hours")],HH:[J,q("hours")],hh:[J,q("hours")],D:[J,q("day")],DD:[kt,q("day")],Do:[yt,function(t){var e=nt,r=e.ordinal,n=t.match(/\d+/);if(this.day=n[0],!!r)for(var i=1;i<=31;i+=1)r(i).replace(/\[|\]/g,"")===t&&(this.day=i)}],w:[J,q("week")],ww:[kt,q("week")],M:[J,q("month")],MM:[kt,q("month")],MMM:[yt,function(t){var e=Ft("months"),r=Ft("monthsShort"),n=(r||e.map(function(i){return i.slice(0,3)})).indexOf(t)+1;if(n<1)throw new Error;this.month=n%12||n}],MMMM:[yt,function(t){var e=Ft("months"),r=e.indexOf(t)+1;if(r<1)throw new Error;this.month=r%12||r}],Y:[pr,q("year")],YY:[kt,function(t){this.year=me(t)}],YYYY:[vr,q("year")],Z:oe,ZZ:oe};function wr(t){var e=t.afternoon;if(e!==void 0){var r=t.hours;e?r<12&&(t.hours+=12):r===12&&(t.hours=0),delete t.afternoon}}function _r(t){t=kr(t,nt&&nt.formats);for(var e=t.match(yr),r=e.length,n=0;n<r;n+=1){var i=e[n],o=br[i],d=o&&o[0],k=o&&o[1];k?e[n]={regex:d,parser:k}:e[n]=i.replace(/^\[|\]$/g,"")}return function(h){for(var _={},T=0,M=0;T<r;T+=1){var S=e[T];if(typeof S=="string")M+=S.length;else{var D=S.regex,N=S.parser,O=h.slice(M),C=D.exec(O),P=C[0];N.call(_,P),h=h.replace(P,"")}}return wr(_),_}}var Dr=function(e,r,n,i){try{if(["x","X"].indexOf(r)>-1)return new Date((r==="X"?1e3:1)*e);var o=_r(r),d=o(e),k=d.year,h=d.month,_=d.day,T=d.hours,M=d.minutes,S=d.seconds,D=d.milliseconds,N=d.zone,O=d.week,C=new Date,P=_||(!k&&!h?C.getDate():1),U=k||C.getFullYear(),z=0;k&&!h||(z=h>0?h-1:C.getMonth());var G=T||0,H=M||0,E=S||0,p=D||0;if(N)return new Date(Date.UTC(U,z,P,G,H,E,p+N.offset*60*1e3));if(n)return new Date(Date.UTC(U,z,P,G,H,E,p));var y;return y=new Date(U,z,P,G,H,E,p),O&&(y=i(y).week(O).toDate()),y}catch{return new Date("")}};const Sr=function(t,e,r){r.p.customParseFormat=!0,t&&t.parseTwoDigitYear&&(me=t.parseTwoDigitYear);var n=e.prototype,i=n.parse;n.parse=function(o){var d=o.date,k=o.utc,h=o.args;this.$u=k;var _=h[1];if(typeof _=="string"){var T=h[2]===!0,M=h[3]===!0,S=T||M,D=h[2];M&&(D=h[2]),nt=this.$locale(),!T&&D&&(nt=r.Ls[D]),this.$d=Dr(d,_,k,r),this.init(),D&&D!==!0&&(this.$L=this.locale(D).$L),S&&d!=this.format(_)&&(this.$d=new Date("")),nt={}}else if(_ instanceof Array)for(var N=_.length,O=1;O<=N;O+=1){h[1]=_[O-1];var C=r.apply(this,h);if(C.isValid()){this.$d=C.$d,this.$L=C.$L,this.init();break}O===N&&(this.$d=new Date(""))}else i.call(this,o)}},Cr=function(t,e){var r=e.prototype,n=r.format;r.format=function(i){var o=this,d=this.$locale();if(!this.isValid())return n.bind(this)(i);var k=this.$utils(),h=i||ur,_=h.replace(/\[([^\]]+)]|Q|wo|ww|w|WW|W|zzz|z|gggg|GGGG|Do|X|x|k{1,2}|S/g,function(T){switch(T){case"Q":return Math.ceil((o.$M+1)/3);case"Do":return d.ordinal(o.$D);case"gggg":return o.weekYear();case"GGGG":return o.isoWeekYear();case"wo":return d.ordinal(o.week(),"W");case"w":case"ww":return k.s(o.week(),T==="w"?1:2,"0");case"W":case"WW":return k.s(o.isoWeek(),T==="W"?1:2,"0");case"k":case"kk":return k.s(String(o.$H===0?24:o.$H),T==="k"?1:2,"0");case"X":return Math.floor(o.$d.getTime()/1e3);case"x":return o.$d.getTime();case"z":return"["+o.offsetName()+"]";case"zzz":return"["+o.offsetName("long")+"]";default:return T}});return n.bind(this)(_)}};var ke={exports:{}};(function(t,e){(function(r,n){t.exports=n()})(Se,function(){var r,n,i=1e3,o=6e4,d=36e5,k=864e5,h=31536e6,_=2628e6,T=/^(-|\+)?P(?:([-+]?[0-9,.]*)Y)?(?:([-+]?[0-9,.]*)M)?(?:([-+]?[0-9,.]*)W)?(?:([-+]?[0-9,.]*)D)?(?:T(?:([-+]?[0-9,.]*)H)?(?:([-+]?[0-9,.]*)M)?(?:([-+]?[0-9,.]*)S)?)?$/,M=/\[([^\]]+)]|YYYY|YY|Y|M{1,2}|D{1,2}|H{1,2}|m{1,2}|s{1,2}|SSS/g,S={years:h,months:_,days:k,hours:d,minutes:o,seconds:i,milliseconds:1,weeks:6048e5},D=function(E){return E instanceof G},N=function(E,p,y){return new G(E,y,p.$l)},O=function(E){return n.p(E)+"s"},C=function(E){return E<0},P=function(E){return C(E)?Math.ceil(E):Math.floor(E)},U=function(E){return Math.abs(E)},z=function(E,p){return E?C(E)?{negative:!0,format:""+U(E)+p}:{negative:!1,format:""+E+p}:{negative:!1,format:""}},G=function(){function E(y,L,g){var w=this;if(this.$d={},this.$l=g,y===void 0&&(this.$ms=0,this.parseFromMilliseconds()),L)return N(y*S[O(L)],this);if(typeof y=="number")return this.$ms=y,this.parseFromMilliseconds(),this;if(typeof y=="object")return Object.keys(y).forEach(function(a){w.$d[O(a)]=y[a]}),this.calMilliseconds(),this;if(typeof y=="string"){var x=y.match(T);if(x){var b=x.slice(2).map(function(a){return a!=null?Number(a):0});return this.$d.years=b[0],this.$d.months=b[1],this.$d.weeks=b[2],this.$d.days=b[3],this.$d.hours=b[4],this.$d.minutes=b[5],this.$d.seconds=b[6],this.calMilliseconds(),this}}return this}var p=E.prototype;return p.calMilliseconds=function(){var y=this;this.$ms=Object.keys(this.$d).reduce(function(L,g){return L+(y.$d[g]||0)*S[g]},0)},p.parseFromMilliseconds=function(){var y=this.$ms;this.$d.years=P(y/h),y%=h,this.$d.months=P(y/_),y%=_,this.$d.days=P(y/k),y%=k,this.$d.hours=P(y/d),y%=d,this.$d.minutes=P(y/o),y%=o,this.$d.seconds=P(y/i),y%=i,this.$d.milliseconds=y},p.toISOString=function(){var y=z(this.$d.years,"Y"),L=z(this.$d.months,"M"),g=+this.$d.days||0;this.$d.weeks&&(g+=7*this.$d.weeks);var w=z(g,"D"),x=z(this.$d.hours,"H"),b=z(this.$d.minutes,"M"),a=this.$d.seconds||0;this.$d.milliseconds&&(a+=this.$d.milliseconds/1e3,a=Math.round(1e3*a)/1e3);var m=z(a,"S"),v=y.negative||L.negative||w.negative||x.negative||b.negative||m.negative,f=x.format||b.format||m.format?"T":"",F=(v?"-":"")+"P"+y.format+L.format+w.format+f+x.format+b.format+m.format;return F==="P"||F==="-P"?"P0D":F},p.toJSON=function(){return this.toISOString()},p.format=function(y){var L=y||"YYYY-MM-DDTHH:mm:ss",g={Y:this.$d.years,YY:n.s(this.$d.years,2,"0"),YYYY:n.s(this.$d.years,4,"0"),M:this.$d.months,MM:n.s(this.$d.months,2,"0"),D:this.$d.days,DD:n.s(this.$d.days,2,"0"),H:this.$d.hours,HH:n.s(this.$d.hours,2,"0"),m:this.$d.minutes,mm:n.s(this.$d.minutes,2,"0"),s:this.$d.seconds,ss:n.s(this.$d.seconds,2,"0"),SSS:n.s(this.$d.milliseconds,3,"0")};return L.replace(M,function(w,x){return x||String(g[w])})},p.as=function(y){return this.$ms/S[O(y)]},p.get=function(y){var L=this.$ms,g=O(y);return g==="milliseconds"?L%=1e3:L=g==="weeks"?P(L/S[g]):this.$d[g],L||0},p.add=function(y,L,g){var w;return w=L?y*S[O(L)]:D(y)?y.$ms:N(y,this).$ms,N(this.$ms+w*(g?-1:1),this)},p.subtract=function(y,L){return this.add(y,L,!0)},p.locale=function(y){var L=this.clone();return L.$l=y,L},p.clone=function(){return N(this.$ms,this)},p.humanize=function(y){return r().add(this.$ms,"ms").locale(this.$l).fromNow(!y)},p.valueOf=function(){return this.asMilliseconds()},p.milliseconds=function(){return this.get("milliseconds")},p.asMilliseconds=function(){return this.as("milliseconds")},p.seconds=function(){return this.get("seconds")},p.asSeconds=function(){return this.as("seconds")},p.minutes=function(){return this.get("minutes")},p.asMinutes=function(){return this.as("minutes")},p.hours=function(){return this.get("hours")},p.asHours=function(){return this.as("hours")},p.days=function(){return this.get("days")},p.asDays=function(){return this.as("days")},p.weeks=function(){return this.get("weeks")},p.asWeeks=function(){return this.as("weeks")},p.months=function(){return this.get("months")},p.asMonths=function(){return this.as("months")},p.years=function(){return this.get("years")},p.asYears=function(){return this.as("years")},E}(),H=function(E,p,y){return E.add(p.years()*y,"y").add(p.months()*y,"M").add(p.days()*y,"d").add(p.hours()*y,"h").add(p.minutes()*y,"m").add(p.seconds()*y,"s").add(p.milliseconds()*y,"ms")};return function(E,p,y){r=y,n=y().$utils(),y.duration=function(w,x){var b=y.locale();return N(w,{$l:b},x)},y.isDuration=D;var L=p.prototype.add,g=p.prototype.subtract;p.prototype.add=function(w,x){return D(w)?H(this,w,1):L.bind(this)(w,x)},p.prototype.subtract=function(w,x){return D(w)?H(this,w,-1):g.bind(this)(w,x)}}})})(ke);var Mr=ke.exports;const Er=Ce(Mr);var Ot=function(){var t=u(function(b,a,m,v){for(m=m||{},v=b.length;v--;m[b[v]]=a);return m},"o"),e=[6,8,10,12,13,14,15,16,17,18,20,21,22,23,24,25,26,27,28,29,30,31,33,35,36,38,40],r=[1,26],n=[1,27],i=[1,28],o=[1,29],d=[1,30],k=[1,31],h=[1,32],_=[1,33],T=[1,34],M=[1,9],S=[1,10],D=[1,11],N=[1,12],O=[1,13],C=[1,14],P=[1,15],U=[1,16],z=[1,19],G=[1,20],H=[1,21],E=[1,22],p=[1,23],y=[1,25],L=[1,35],g={trace:u(function(){},"trace"),yy:{},symbols_:{error:2,start:3,gantt:4,document:5,EOF:6,line:7,SPACE:8,statement:9,NL:10,weekday:11,weekday_monday:12,weekday_tuesday:13,weekday_wednesday:14,weekday_thursday:15,weekday_friday:16,weekday_saturday:17,weekday_sunday:18,weekend:19,weekend_friday:20,weekend_saturday:21,dateFormat:22,inclusiveEndDates:23,topAxis:24,axisFormat:25,tickInterval:26,excludes:27,includes:28,todayMarker:29,title:30,acc_title:31,acc_title_value:32,acc_descr:33,acc_descr_value:34,acc_descr_multiline_value:35,section:36,clickStatement:37,taskTxt:38,taskData:39,click:40,callbackname:41,callbackargs:42,href:43,clickStatementDebug:44,$accept:0,$end:1},terminals_:{2:"error",4:"gantt",6:"EOF",8:"SPACE",10:"NL",12:"weekday_monday",13:"weekday_tuesday",14:"weekday_wednesday",15:"weekday_thursday",16:"weekday_friday",17:"weekday_saturday",18:"weekday_sunday",20:"weekend_friday",21:"weekend_saturday",22:"dateFormat",23:"inclusiveEndDates",24:"topAxis",25:"axisFormat",26:"tickInterval",27:"excludes",28:"includes",29:"todayMarker",30:"title",31:"acc_title",32:"acc_title_value",33:"acc_descr",34:"acc_descr_value",35:"acc_descr_multiline_value",36:"section",38:"taskTxt",39:"taskData",40:"click",41:"callbackname",42:"callbackargs",43:"href"},productions_:[0,[3,3],[5,0],[5,2],[7,2],[7,1],[7,1],[7,1],[11,1],[11,1],[11,1],[11,1],[11,1],[11,1],[11,1],[19,1],[19,1],[9,1],[9,1],[9,1],[9,1],[9,1],[9,1],[9,1],[9,1],[9,1],[9,1],[9,1],[9,2],[9,2],[9,1],[9,1],[9,1],[9,2],[37,2],[37,3],[37,3],[37,4],[37,3],[37,4],[37,2],[44,2],[44,3],[44,3],[44,4],[44,3],[44,4],[44,2]],performAction:u(function(a,m,v,f,F,s,$){var l=s.length-1;switch(F){case 1:return s[l-1];case 2:this.$=[];break;case 3:s[l-1].push(s[l]),this.$=s[l-1];break;case 4:case 5:this.$=s[l];break;case 6:case 7:this.$=[];break;case 8:f.setWeekday("monday");break;case 9:f.setWeekday("tuesday");break;case 10:f.setWeekday("wednesday");break;case 11:f.setWeekday("thursday");break;case 12:f.setWeekday("friday");break;case 13:f.setWeekday("saturday");break;case 14:f.setWeekday("sunday");break;case 15:f.setWeekend("friday");break;case 16:f.setWeekend("saturday");break;case 17:f.setDateFormat(s[l].substr(11)),this.$=s[l].substr(11);break;case 18:f.enableInclusiveEndDates(),this.$=s[l].substr(18);break;case 19:f.TopAxis(),this.$=s[l].substr(8);break;case 20:f.setAxisFormat(s[l].substr(11)),this.$=s[l].substr(11);break;case 21:f.setTickInterval(s[l].substr(13)),this.$=s[l].substr(13);break;case 22:f.setExcludes(s[l].substr(9)),this.$=s[l].substr(9);break;case 23:f.setIncludes(s[l].substr(9)),this.$=s[l].substr(9);break;case 24:f.setTodayMarker(s[l].substr(12)),this.$=s[l].substr(12);break;case 27:f.setDiagramTitle(s[l].substr(6)),this.$=s[l].substr(6);break;case 28:this.$=s[l].trim(),f.setAccTitle(this.$);break;case 29:case 30:this.$=s[l].trim(),f.setAccDescription(this.$);break;case 31:f.addSection(s[l].substr(8)),this.$=s[l].substr(8);break;case 33:f.addTask(s[l-1],s[l]),this.$="task";break;case 34:this.$=s[l-1],f.setClickEvent(s[l-1],s[l],null);break;case 35:this.$=s[l-2],f.setClickEvent(s[l-2],s[l-1],s[l]);break;case 36:this.$=s[l-2],f.setClickEvent(s[l-2],s[l-1],null),f.setLink(s[l-2],s[l]);break;case 37:this.$=s[l-3],f.setClickEvent(s[l-3],s[l-2],s[l-1]),f.setLink(s[l-3],s[l]);break;case 38:this.$=s[l-2],f.setClickEvent(s[l-2],s[l],null),f.setLink(s[l-2],s[l-1]);break;case 39:this.$=s[l-3],f.setClickEvent(s[l-3],s[l-1],s[l]),f.setLink(s[l-3],s[l-2]);break;case 40:this.$=s[l-1],f.setLink(s[l-1],s[l]);break;case 41:case 47:this.$=s[l-1]+" "+s[l];break;case 42:case 43:case 45:this.$=s[l-2]+" "+s[l-1]+" "+s[l];break;case 44:case 46:this.$=s[l-3]+" "+s[l-2]+" "+s[l-1]+" "+s[l];break}},"anonymous"),table:[{3:1,4:[1,2]},{1:[3]},t(e,[2,2],{5:3}),{6:[1,4],7:5,8:[1,6],9:7,10:[1,8],11:17,12:r,13:n,14:i,15:o,16:d,17:k,18:h,19:18,20:_,21:T,22:M,23:S,24:D,25:N,26:O,27:C,28:P,29:U,30:z,31:G,33:H,35:E,36:p,37:24,38:y,40:L},t(e,[2,7],{1:[2,1]}),t(e,[2,3]),{9:36,11:17,12:r,13:n,14:i,15:o,16:d,17:k,18:h,19:18,20:_,21:T,22:M,23:S,24:D,25:N,26:O,27:C,28:P,29:U,30:z,31:G,33:H,35:E,36:p,37:24,38:y,40:L},t(e,[2,5]),t(e,[2,6]),t(e,[2,17]),t(e,[2,18]),t(e,[2,19]),t(e,[2,20]),t(e,[2,21]),t(e,[2,22]),t(e,[2,23]),t(e,[2,24]),t(e,[2,25]),t(e,[2,26]),t(e,[2,27]),{32:[1,37]},{34:[1,38]},t(e,[2,30]),t(e,[2,31]),t(e,[2,32]),{39:[1,39]},t(e,[2,8]),t(e,[2,9]),t(e,[2,10]),t(e,[2,11]),t(e,[2,12]),t(e,[2,13]),t(e,[2,14]),t(e,[2,15]),t(e,[2,16]),{41:[1,40],43:[1,41]},t(e,[2,4]),t(e,[2,28]),t(e,[2,29]),t(e,[2,33]),t(e,[2,34],{42:[1,42],43:[1,43]}),t(e,[2,40],{41:[1,44]}),t(e,[2,35],{43:[1,45]}),t(e,[2,36]),t(e,[2,38],{42:[1,46]}),t(e,[2,37]),t(e,[2,39])],defaultActions:{},parseError:u(function(a,m){if(m.recoverable)this.trace(a);else{var v=new Error(a);throw v.hash=m,v}},"parseError"),parse:u(function(a){var m=this,v=[0],f=[],F=[null],s=[],$=this.table,l="",j=0,c=0,I=2,Y=1,W=s.slice.call(arguments,1),A=Object.create(this.lexer),R={yy:{}};for(var V in this.yy)Object.prototype.hasOwnProperty.call(this.yy,V)&&(R.yy[V]=this.yy[V]);A.setInput(a,R.yy),R.yy.lexer=A,R.yy.parser=this,typeof A.yylloc>"u"&&(A.yylloc={});var mt=A.yylloc;s.push(mt);var Mt=A.options&&A.options.ranges;typeof R.yy.parseError=="function"?this.parseError=R.yy.parseError:this.parseError=Object.getPrototypeOf(this).parseError;function De(Q){v.length=v.length-2*Q,F.length=F.length-Q,s.length=s.length-Q}u(De,"popStack");function Zt(){var Q;return Q=f.pop()||A.lex()||Y,typeof Q!="number"&&(Q instanceof Array&&(f=Q,Q=f.pop()),Q=m.symbols_[Q]||Q),Q}u(Zt,"lex");for(var Z,it,K,Et,ot={},vt,et,Qt,pt;;){if(it=v[v.length-1],this.defaultActions[it]?K=this.defaultActions[it]:((Z===null||typeof Z>"u")&&(Z=Zt()),K=$[it]&&$[it][Z]),typeof K>"u"||!K.length||!K[0]){var It="";pt=[];for(vt in $[it])this.terminals_[vt]&&vt>I&&pt.push("'"+this.terminals_[vt]+"'");A.showPosition?It="Parse error on line "+(j+1)+`:
`+A.showPosition()+`
Expecting `+pt.join(", ")+", got '"+(this.terminals_[Z]||Z)+"'":It="Parse error on line "+(j+1)+": Unexpected "+(Z==Y?"end of input":"'"+(this.terminals_[Z]||Z)+"'"),this.parseError(It,{text:A.match,token:this.terminals_[Z]||Z,line:A.yylineno,loc:mt,expected:pt})}if(K[0]instanceof Array&&K.length>1)throw new Error("Parse Error: multiple actions possible at state: "+it+", token: "+Z);switch(K[0]){case 1:v.push(Z),F.push(A.yytext),s.push(A.yylloc),v.push(K[1]),Z=null,c=A.yyleng,l=A.yytext,j=A.yylineno,mt=A.yylloc;break;case 2:if(et=this.productions_[K[1]][1],ot.$=F[F.length-et],ot._$={first_line:s[s.length-(et||1)].first_line,last_line:s[s.length-1].last_line,first_column:s[s.length-(et||1)].first_column,last_column:s[s.length-1].last_column},Mt&&(ot._$.range=[s[s.length-(et||1)].range[0],s[s.length-1].range[1]]),Et=this.performAction.apply(ot,[l,c,j,R.yy,K[1],F,s].concat(W)),typeof Et<"u")return Et;et&&(v=v.slice(0,-1*et*2),F=F.slice(0,-1*et),s=s.slice(0,-1*et)),v.push(this.productions_[K[1]][0]),F.push(ot.$),s.push(ot._$),Qt=$[v[v.length-2]][v[v.length-1]],v.push(Qt);break;case 3:return!0}}return!0},"parse")},w=function(){var b={EOF:1,parseError:u(function(m,v){if(this.yy.parser)this.yy.parser.parseError(m,v);else throw new Error(m)},"parseError"),setInput:u(function(a,m){return this.yy=m||this.yy||{},this._input=a,this._more=this._backtrack=this.done=!1,this.yylineno=this.yyleng=0,this.yytext=this.matched=this.match="",this.conditionStack=["INITIAL"],this.yylloc={first_line:1,first_column:0,last_line:1,last_column:0},this.options.ranges&&(this.yylloc.range=[0,0]),this.offset=0,this},"setInput"),input:u(function(){var a=this._input[0];this.yytext+=a,this.yyleng++,this.offset++,this.match+=a,this.matched+=a;var m=a.match(/(?:\r\n?|\n).*/g);return m?(this.yylineno++,this.yylloc.last_line++):this.yylloc.last_column++,this.options.ranges&&this.yylloc.range[1]++,this._input=this._input.slice(1),a},"input"),unput:u(function(a){var m=a.length,v=a.split(/(?:\r\n?|\n)/g);this._input=a+this._input,this.yytext=this.yytext.substr(0,this.yytext.length-m),this.offset-=m;var f=this.match.split(/(?:\r\n?|\n)/g);this.match=this.match.substr(0,this.match.length-1),this.matched=this.matched.substr(0,this.matched.length-1),v.length-1&&(this.yylineno-=v.length-1);var F=this.yylloc.range;return this.yylloc={first_line:this.yylloc.first_line,last_line:this.yylineno+1,first_column:this.yylloc.first_column,last_column:v?(v.length===f.length?this.yylloc.first_column:0)+f[f.length-v.length].length-v[0].length:this.yylloc.first_column-m},this.options.ranges&&(this.yylloc.range=[F[0],F[0]+this.yyleng-m]),this.yyleng=this.yytext.length,this},"unput"),more:u(function(){return this._more=!0,this},"more"),reject:u(function(){if(this.options.backtrack_lexer)this._backtrack=!0;else return this.parseError("Lexical error on line "+(this.yylineno+1)+`. You can only invoke reject() in the lexer when the lexer is of the backtracking persuasion (options.backtrack_lexer = true).
`+this.showPosition(),{text:"",token:null,line:this.yylineno});return this},"reject"),less:u(function(a){this.unput(this.match.slice(a))},"less"),pastInput:u(function(){var a=this.matched.substr(0,this.matched.length-this.match.length);return(a.length>20?"...":"")+a.substr(-20).replace(/\n/g,"")},"pastInput"),upcomingInput:u(function(){var a=this.match;return a.length<20&&(a+=this._input.substr(0,20-a.length)),(a.substr(0,20)+(a.length>20?"...":"")).replace(/\n/g,"")},"upcomingInput"),showPosition:u(function(){var a=this.pastInput(),m=new Array(a.length+1).join("-");return a+this.upcomingInput()+`
`+m+"^"},"showPosition"),test_match:u(function(a,m){var v,f,F;if(this.options.backtrack_lexer&&(F={yylineno:this.yylineno,yylloc:{first_line:this.yylloc.first_line,last_line:this.last_line,first_column:this.yylloc.first_column,last_column:this.yylloc.last_column},yytext:this.yytext,match:this.match,matches:this.matches,matched:this.matched,yyleng:this.yyleng,offset:this.offset,_more:this._more,_input:this._input,yy:this.yy,conditionStack:this.conditionStack.slice(0),done:this.done},this.options.ranges&&(F.yylloc.range=this.yylloc.range.slice(0))),f=a[0].match(/(?:\r\n?|\n).*/g),f&&(this.yylineno+=f.length),this.yylloc={first_line:this.yylloc.last_line,last_line:this.yylineno+1,first_column:this.yylloc.last_column,last_column:f?f[f.length-1].length-f[f.length-1].match(/\r?\n?/)[0].length:this.yylloc.last_column+a[0].length},this.yytext+=a[0],this.match+=a[0],this.matches=a,this.yyleng=this.yytext.length,this.options.ranges&&(this.yylloc.range=[this.offset,this.offset+=this.yyleng]),this._more=!1,this._backtrack=!1,this._input=this._input.slice(a[0].length),this.matched+=a[0],v=this.performAction.call(this,this.yy,this,m,this.conditionStack[this.conditionStack.length-1]),this.done&&this._input&&(this.done=!1),v)return v;if(this._backtrack){for(var s in F)this[s]=F[s];return!1}return!1},"test_match"),next:u(function(){if(this.done)return this.EOF;this._input||(this.done=!0);var a,m,v,f;this._more||(this.yytext="",this.match="");for(var F=this._currentRules(),s=0;s<F.length;s++)if(v=this._input.match(this.rules[F[s]]),v&&(!m||v[0].length>m[0].length)){if(m=v,f=s,this.options.backtrack_lexer){if(a=this.test_match(v,F[s]),a!==!1)return a;if(this._backtrack){m=!1;continue}else return!1}else if(!this.options.flex)break}return m?(a=this.test_match(m,F[f]),a!==!1?a:!1):this._input===""?this.EOF:this.parseError("Lexical error on line "+(this.yylineno+1)+`. Unrecognized text.
`+this.showPosition(),{text:"",token:null,line:this.yylineno})},"next"),lex:u(function(){var m=this.next();return m||this.lex()},"lex"),begin:u(function(m){this.conditionStack.push(m)},"begin"),popState:u(function(){var m=this.conditionStack.length-1;return m>0?this.conditionStack.pop():this.conditionStack[0]},"popState"),_currentRules:u(function(){return this.conditionStack.length&&this.conditionStack[this.conditionStack.length-1]?this.conditions[this.conditionStack[this.conditionStack.length-1]].rules:this.conditions.INITIAL.rules},"_currentRules"),topState:u(function(m){return m=this.conditionStack.length-1-Math.abs(m||0),m>=0?this.conditionStack[m]:"INITIAL"},"topState"),pushState:u(function(m){this.begin(m)},"pushState"),stateStackSize:u(function(){return this.conditionStack.length},"stateStackSize"),options:{"case-insensitive":!0},performAction:u(function(m,v,f,F){switch(f){case 0:return this.begin("open_directive"),"open_directive";case 1:return this.begin("acc_title"),31;case 2:return this.popState(),"acc_title_value";case 3:return this.begin("acc_descr"),33;case 4:return this.popState(),"acc_descr_value";case 5:this.begin("acc_descr_multiline");break;case 6:this.popState();break;case 7:return"acc_descr_multiline_value";case 8:break;case 9:break;case 10:break;case 11:return 10;case 12:break;case 13:break;case 14:this.begin("href");break;case 15:this.popState();break;case 16:return 43;case 17:this.begin("callbackname");break;case 18:this.popState();break;case 19:this.popState(),this.begin("callbackargs");break;case 20:return 41;case 21:this.popState();break;case 22:return 42;case 23:this.begin("click");break;case 24:this.popState();break;case 25:return 40;case 26:return 4;case 27:return 22;case 28:return 23;case 29:return 24;case 30:return 25;case 31:return 26;case 32:return 28;case 33:return 27;case 34:return 29;case 35:return 12;case 36:return 13;case 37:return 14;case 38:return 15;case 39:return 16;case 40:return 17;case 41:return 18;case 42:return 20;case 43:return 21;case 44:return"date";case 45:return 30;case 46:return"accDescription";case 47:return 36;case 48:return 38;case 49:return 39;case 50:return":";case 51:return 6;case 52:return"INVALID"}},"anonymous"),rules:[/^(?:%%\{)/i,/^(?:accTitle\s*:\s*)/i,/^(?:(?!\n||)*[^\n]*)/i,/^(?:accDescr\s*:\s*)/i,/^(?:(?!\n||)*[^\n]*)/i,/^(?:accDescr\s*\{\s*)/i,/^(?:[\}])/i,/^(?:[^\}]*)/i,/^(?:%%(?!\{)*[^\n]*)/i,/^(?:[^\}]%%*[^\n]*)/i,/^(?:%%*[^\n]*[\n]*)/i,/^(?:[\n]+)/i,/^(?:\s+)/i,/^(?:%[^\n]*)/i,/^(?:href[\s]+["])/i,/^(?:["])/i,/^(?:[^"]*)/i,/^(?:call[\s]+)/i,/^(?:\([\s]*\))/i,/^(?:\()/i,/^(?:[^(]*)/i,/^(?:\))/i,/^(?:[^)]*)/i,/^(?:click[\s]+)/i,/^(?:[\s\n])/i,/^(?:[^\s\n]*)/i,/^(?:gantt\b)/i,/^(?:dateFormat\s[^#\n;]+)/i,/^(?:inclusiveEndDates\b)/i,/^(?:topAxis\b)/i,/^(?:axisFormat\s[^#\n;]+)/i,/^(?:tickInterval\s[^#\n;]+)/i,/^(?:includes\s[^#\n;]+)/i,/^(?:excludes\s[^#\n;]+)/i,/^(?:todayMarker\s[^\n;]+)/i,/^(?:weekday\s+monday\b)/i,/^(?:weekday\s+tuesday\b)/i,/^(?:weekday\s+wednesday\b)/i,/^(?:weekday\s+thursday\b)/i,/^(?:weekday\s+friday\b)/i,/^(?:weekday\s+saturday\b)/i,/^(?:weekday\s+sunday\b)/i,/^(?:weekend\s+friday\b)/i,/^(?:weekend\s+saturday\b)/i,/^(?:\d\d\d\d-\d\d-\d\d\b)/i,/^(?:title\s[^\n]+)/i,/^(?:accDescription\s[^#\n;]+)/i,/^(?:section\s[^\n]+)/i,/^(?:[^:\n]+)/i,/^(?::[^#\n;]+)/i,/^(?::)/i,/^(?:$)/i,/^(?:.)/i],conditions:{acc_descr_multiline:{rules:[6,7],inclusive:!1},acc_descr:{rules:[4],inclusive:!1},acc_title:{rules:[2],inclusive:!1},callbackargs:{rules:[21,22],inclusive:!1},callbackname:{rules:[18,19,20],inclusive:!1},href:{rules:[15,16],inclusive:!1},click:{rules:[24,25],inclusive:!1},INITIAL:{rules:[0,1,3,5,8,9,10,11,12,13,14,17,23,26,27,28,29,30,31,32,33,34,35,36,37,38,39,40,41,42,43,44,45,46,47,48,49,50,51,52],inclusive:!0}}};return b}();g.lexer=w;function x(){this.yy={}}return u(x,"Parser"),x.prototype=g,g.Parser=x,new x}();Ot.parser=Ot;var Ir=Ot;X.extend(fr);X.extend(Sr);X.extend(Cr);var le={friday:5,saturday:6},tt="",Pt="",zt=void 0,Rt="",dt=[],ft=[],Ht=new Map,Bt=[],St=[],ht="",Gt="",ye=["active","done","crit","milestone","vert"],jt=[],ct="",gt=!1,Xt=!1,Ut="sunday",Ct="saturday",Wt=0,Yr=u(function(){Bt=[],St=[],ht="",jt=[],_t=0,Nt=void 0,Dt=void 0,B=[],tt="",Pt="",Gt="",zt=void 0,Rt="",dt=[],ft=[],gt=!1,Xt=!1,Wt=0,Ht=new Map,ct="",We(),Ut="sunday",Ct="saturday"},"clear"),Ar=u(function(t){ct=t},"setDiagramId"),Fr=u(function(t){Pt=t},"setAxisFormat"),$r=u(function(){return Pt},"getAxisFormat"),Lr=u(function(t){zt=t},"setTickInterval"),Or=u(function(){return zt},"getTickInterval"),Wr=u(function(t){Rt=t},"setTodayMarker"),Vr=u(function(){return Rt},"getTodayMarker"),Nr=u(function(t){tt=t},"setDateFormat"),Pr=u(function(){gt=!0},"enableInclusiveEndDates"),zr=u(function(){return gt},"endDatesAreInclusive"),Rr=u(function(){Xt=!0},"enableTopAxis"),Hr=u(function(){return Xt},"topAxisEnabled"),Br=u(function(t){Gt=t},"setDisplayMode"),Gr=u(function(){return Gt},"getDisplayMode"),jr=u(function(){return tt},"getDateFormat"),ge=u((t,e)=>{const r=e.toLowerCase().split(/[\s,]+/).filter(n=>n!=="");return[...new Set([...t,...r])]},"mergeTokens"),Xr=u(function(t){dt=ge(dt,t)},"setIncludes"),Ur=u(function(){return dt},"getIncludes"),qr=u(function(t){ft=ge(ft,t)},"setExcludes"),Zr=u(function(){return ft},"getExcludes"),Qr=u(function(){return Ht},"getLinks"),Kr=u(function(t){ht=t,Bt.push(t)},"addSection"),Jr=u(function(){return Bt},"getSections"),tn=u(function(){let t=ue();const e=10;let r=0;for(;!t&&r<e;)t=ue(),r++;return St=B,St},"getTasks"),ve=u(function(t,e,r,n){const i=t.format(e.trim()),o=t.format("YYYY-MM-DD");return n.includes(i)||n.includes(o)?!1:r.includes("weekends")&&(t.isoWeekday()===le[Ct]||t.isoWeekday()===le[Ct]+1)||r.includes(t.format("dddd").toLowerCase())?!0:r.includes(i)||r.includes(o)},"isInvalidDate"),en=u(function(t){Ut=t},"setWeekday"),rn=u(function(){return Ut},"getWeekday"),nn=u(function(t){Ct=t},"setWeekend"),pe=u(function(t,e,r,n){if(!r.length||t.manualEndTime)return;let i;t.startTime instanceof Date?i=X(t.startTime):i=X(t.startTime,e,!0),i=i.add(1,"d");let o;t.endTime instanceof Date?o=X(t.endTime):o=X(t.endTime,e,!0);const[d,k]=sn(i,o,e,r,n);t.endTime=d.toDate(),t.renderEndTime=k},"checkTaskDates"),sn=u(function(t,e,r,n,i){let o=!1,d=null;const k=e.add(1e4,"d");for(;t<=e;){if(o||(d=e.toDate()),o=ve(t,r,n,i),o&&(e=e.add(1,"d"),e>k))throw new Error("Failed to find a valid date that was not excluded by `excludes` after 10,000 iterations.");t=t.add(1,"d")}return[e,d]},"fixTaskDates"),Vt=u(function(t,e,r){if(r=r.trim(),u(k=>{const h=k.trim();return h==="x"||h==="X"},"isTimestampFormat")(e)&&/^\d+$/.test(r))return new Date(Number(r));const o=/^after\s+(?<ids>[\d\w- ]+)/.exec(r);if(o!==null){let k=null;for(const _ of o.groups.ids.split(" ")){let T=at(_);T!==void 0&&(!k||T.endTime>k.endTime)&&(k=T)}if(k)return k.endTime;const h=new Date;return h.setHours(0,0,0,0),h}let d=X(r,e.trim(),!0);if(d.isValid())return d.toDate();{st.debug("Invalid date:"+r),st.debug("With date format:"+e.trim());const k=new Date(r);if(k===void 0||isNaN(k.getTime())||k.getFullYear()<-1e4||k.getFullYear()>1e4)throw new Error("Invalid date:"+r);return k}},"getStartDate"),Te=u(function(t){const e=/^(\d+(?:\.\d+)?)([Mdhmswy]|ms)$/.exec(t.trim());return e!==null?[Number.parseFloat(e[1]),e[2]]:[NaN,"ms"]},"parseDuration"),xe=u(function(t,e,r,n=!1){r=r.trim();const o=/^until\s+(?<ids>[\d\w- ]+)/.exec(r);if(o!==null){let T=null;for(const S of o.groups.ids.split(" ")){let D=at(S);D!==void 0&&(!T||D.startTime<T.startTime)&&(T=D)}if(T)return T.startTime;const M=new Date;return M.setHours(0,0,0,0),M}let d=X(r,e.trim(),!0);if(d.isValid())return n&&(d=d.add(1,"d")),d.toDate();let k=X(t);const[h,_]=Te(r);if(!Number.isNaN(h)){const T=k.add(h,_);T.isValid()&&(k=T)}return k.toDate()},"getEndDate"),_t=0,ut=u(function(t){return t===void 0?(_t=_t+1,"task"+_t):t},"parseId"),an=u(function(t,e){let r;e.substr(0,1)===":"?r=e.substr(1,e.length):r=e;const n=r.split(","),i={};qt(n,i,ye);for(let d=0;d<n.length;d++)n[d]=n[d].trim();let o="";switch(n.length){case 1:i.id=ut(),i.startTime=t.endTime,o=n[0];break;case 2:i.id=ut(),i.startTime=Vt(void 0,tt,n[0]),o=n[1];break;case 3:i.id=ut(n[0]),i.startTime=Vt(void 0,tt,n[1]),o=n[2];break}return o&&(i.endTime=xe(i.startTime,tt,o,gt),i.manualEndTime=X(o,"YYYY-MM-DD",!0).isValid(),pe(i,tt,ft,dt)),i},"compileData"),on=u(function(t,e){let r;e.substr(0,1)===":"?r=e.substr(1,e.length):r=e;const n=r.split(","),i={};qt(n,i,ye);for(let o=0;o<n.length;o++)n[o]=n[o].trim();switch(n.length){case 1:i.id=ut(),i.startTime={type:"prevTaskEnd",id:t},i.endTime={data:n[0]};break;case 2:i.id=ut(),i.startTime={type:"getStartDate",startData:n[0]},i.endTime={data:n[1]};break;case 3:i.id=ut(n[0]),i.startTime={type:"getStartDate",startData:n[1]},i.endTime={data:n[2]};break}return i},"parseData"),Nt,Dt,B=[],be={},cn=u(function(t,e){const r={section:ht,type:ht,processed:!1,manualEndTime:!1,renderEndTime:null,raw:{data:e},task:t,classes:[]},n=on(Dt,e);r.raw.startTime=n.startTime,r.raw.endTime=n.endTime,r.id=n.id,r.prevTaskId=Dt,r.active=n.active,r.done=n.done,r.crit=n.crit,r.milestone=n.milestone,r.vert=n.vert,r.vert?r.order=-1:(r.order=Wt,Wt++);const i=B.push(r);Dt=r.id,be[r.id]=i-1},"addTask"),at=u(function(t){const e=be[t];return B[e]},"findTaskById"),ln=u(function(t,e){const r={section:ht,type:ht,description:t,task:t,classes:[]},n=an(Nt,e);r.startTime=n.startTime,r.endTime=n.endTime,r.id=n.id,r.active=n.active,r.done=n.done,r.crit=n.crit,r.milestone=n.milestone,r.vert=n.vert,Nt=r,St.push(r)},"addTaskOrg"),ue=u(function(){const t=u(function(r){const n=B[r];let i="";switch(B[r].raw.startTime.type){case"prevTaskEnd":{const o=at(n.prevTaskId);n.startTime=o.endTime;break}case"getStartDate":i=Vt(void 0,tt,B[r].raw.startTime.startData),i&&(B[r].startTime=i);break}return B[r].startTime&&(B[r].endTime=xe(B[r].startTime,tt,B[r].raw.endTime.data,gt),B[r].endTime&&(B[r].processed=!0,B[r].manualEndTime=X(B[r].raw.endTime.data,"YYYY-MM-DD",!0).isValid(),pe(B[r],tt,ft,dt))),B[r].processed},"compileTask");let e=!0;for(const[r,n]of B.entries())t(r),e=e&&n.processed;return e},"compileTasks"),un=u(function(t,e){let r=e;lt().securityLevel!=="loose"&&(r=Oe(e)),t.split(",").forEach(function(n){at(n)!==void 0&&(_e(n,()=>{window.open(r,"_self")}),Ht.set(n,r))}),we(t,"clickable")},"setLink"),we=u(function(t,e){t.split(",").forEach(function(r){let n=at(r);n!==void 0&&n.classes.push(e)})},"setClass"),dn=u(function(t,e,r){if(lt().securityLevel!=="loose"||e===void 0)return;let n=[];if(typeof r=="string"){n=r.split(/,(?=(?:(?:[^"]*"){2})*[^"]*$)/);for(let o=0;o<n.length;o++){let d=n[o].trim();d.startsWith('"')&&d.endsWith('"')&&(d=d.substr(1,d.length-2)),n[o]=d}}n.length===0&&n.push(t),at(t)!==void 0&&_e(t,()=>{Ve.runFunc(e,...n)})},"setClickFun"),_e=u(function(t,e){jt.push(function(){const r=ct?`${ct}-${t}`:t,n=document.querySelector(`[id="${r}"]`);n!==null&&n.addEventListener("click",function(){e()})},function(){const r=ct?`${ct}-${t}`:t,n=document.querySelector(`[id="${r}-text"]`);n!==null&&n.addEventListener("click",function(){e()})})},"pushFun"),fn=u(function(t,e,r){t.split(",").forEach(function(n){dn(n,e,r)}),we(t,"clickable")},"setClickEvent"),hn=u(function(t){jt.forEach(function(e){e(t)})},"bindFunctions"),mn={getConfig:u(()=>lt().gantt,"getConfig"),clear:Yr,setDateFormat:Nr,getDateFormat:jr,enableInclusiveEndDates:Pr,endDatesAreInclusive:zr,enableTopAxis:Rr,topAxisEnabled:Hr,setAxisFormat:Fr,getAxisFormat:$r,setTickInterval:Lr,getTickInterval:Or,setTodayMarker:Wr,getTodayMarker:Vr,setAccTitle:Fe,getAccTitle:Ae,setDiagramTitle:Ye,getDiagramTitle:Ie,setDiagramId:Ar,setDisplayMode:Br,getDisplayMode:Gr,setAccDescription:Ee,getAccDescription:Me,addSection:Kr,getSections:Jr,getTasks:tn,addTask:cn,findTaskById:at,addTaskOrg:ln,setIncludes:Xr,getIncludes:Ur,setExcludes:qr,getExcludes:Zr,setClickEvent:fn,setLink:un,getLinks:Qr,bindFunctions:hn,parseDuration:Te,isInvalidDate:ve,setWeekday:en,getWeekday:rn,setWeekend:nn};function qt(t,e,r){let n=!0;for(;n;)n=!1,r.forEach(function(i){const o="^\\s*"+i+"\\s*$",d=new RegExp(o);t[0].match(d)&&(e[i]=!0,t.shift(1),n=!0)})}u(qt,"getTaskTags");X.extend(Er);var kn=u(function(){st.debug("Something is calling, setConf, remove the call")},"setConf"),de={monday:Ue,tuesday:Xe,wednesday:je,thursday:Ge,friday:Be,saturday:He,sunday:Re},yn=u((t,e)=>{let r=[...t].map(()=>-1/0),n=[...t].sort((o,d)=>o.startTime-d.startTime||o.order-d.order),i=0;for(const o of n)for(let d=0;d<r.length;d++)if(o.startTime>=r[d]){r[d]=o.endTime,o.order=d+e,d>i&&(i=d);break}return i},"getMaxIntersections"),rt,$t=1e4,gn=u(function(t,e,r,n){const i=lt().gantt;n.db.setDiagramId(e);const o=lt().securityLevel;let d;o==="sandbox"&&(d=Tt("#i"+e));const k=o==="sandbox"?Tt(d.nodes()[0].contentDocument.body):Tt("body"),h=o==="sandbox"?d.nodes()[0].contentDocument:document,_=h.getElementById(e);rt=_.parentElement.offsetWidth,rt===void 0&&(rt=1200),i.useWidth!==void 0&&(rt=i.useWidth);const T=n.db.getTasks(),M=T.filter(g=>!g.vert);let S=[];for(const g of M)S.push(g.type);S=L(S);const D={};let N=2*i.topPadding;if(n.db.getDisplayMode()==="compact"||i.displayMode==="compact"){const g={};for(const x of M)g[x.section]===void 0?g[x.section]=[x]:g[x.section].push(x);let w=0;for(const x of Object.keys(g)){const b=yn(g[x],w)+1;w+=b,N+=b*(i.barHeight+i.barGap),D[x]=b}}else{N+=M.length*(i.barHeight+i.barGap);for(const g of S)D[g]=M.filter(w=>w.type===g).length}_.setAttribute("viewBox","0 0 "+rt+" "+N);const O=k.select(`[id="${e}"]`),C=Ne().domain([Je(T,function(g){return g.startTime}),Ke(T,function(g){return g.endTime})]).rangeRound([0,rt-i.leftPadding-i.rightPadding]);function P(g,w){const x=g.startTime,b=w.startTime;let a=0;return x>b?a=1:x<b&&(a=-1),a}u(P,"taskCompare"),T.sort(P),U(T,rt,N),$e(O,N,rt,i.useMaxWidth),O.append("text").text(n.db.getDiagramTitle()).attr("x",rt/2).attr("y",i.titleTopMargin).attr("class","titleText");function U(g,w,x){const b=i.barHeight,a=b+i.barGap,m=i.topPadding,v=i.leftPadding,f=Pe().domain([0,S.length]).range(["#00B9FA","#F95002"]).interpolate(ze);G(a,m,v,w,x,g,n.db.getExcludes(),n.db.getIncludes()),E(v,m,w,x),z(g,a,m,v,b,f,w),p(a,m),y(v,m,w,x)}u(U,"makeGantt");function z(g,w,x,b,a,m,v){g.sort((c,I)=>c.vert===I.vert?0:c.vert?1:-1);const f=g.filter(c=>!c.vert),s=[...new Set(f.map(c=>c.order))].map(c=>f.find(I=>I.order===c));O.append("g").selectAll("rect").data(s).enter().append("rect").attr("x",0).attr("y",function(c,I){return I=c.order,I*w+x-2}).attr("width",function(){return v-i.rightPadding/2}).attr("height",w).attr("class",function(c){for(const[I,Y]of S.entries())if(c.type===Y)return"section section"+I%i.numberSectionStyles;return"section section0"}).enter();const $=O.append("g").selectAll("rect").data(g).enter(),l=n.db.getLinks();if($.append("rect").attr("id",function(c){return e+"-"+c.id}).attr("rx",3).attr("ry",3).attr("x",function(c){return c.milestone?C(c.startTime)+b+.5*(C(c.endTime)-C(c.startTime))-.5*a:C(c.startTime)+b}).attr("y",function(c,I){return I=c.order,c.vert?i.gridLineStartPadding:I*w+x}).attr("width",function(c){return c.milestone?a:c.vert?.08*a:C(c.renderEndTime||c.endTime)-C(c.startTime)}).attr("height",function(c){return c.vert?f.length*(i.barHeight+i.barGap)+i.barHeight*2:a}).attr("transform-origin",function(c,I){return I=c.order,(C(c.startTime)+b+.5*(C(c.endTime)-C(c.startTime))).toString()+"px "+(I*w+x+.5*a).toString()+"px"}).attr("class",function(c){const I="task";let Y="";c.classes.length>0&&(Y=c.classes.join(" "));let W=0;for(const[R,V]of S.entries())c.type===V&&(W=R%i.numberSectionStyles);let A="";return c.active?c.crit?A+=" activeCrit":A=" active":c.done?c.crit?A=" doneCrit":A=" done":c.crit&&(A+=" crit"),A.length===0&&(A=" task"),c.milestone&&(A=" milestone "+A),c.vert&&(A=" vert "+A),A+=W,A+=" "+Y,I+A}),$.append("text").attr("id",function(c){return e+"-"+c.id+"-text"}).text(function(c){return c.task}).attr("font-size",i.fontSize).attr("x",function(c){let I=C(c.startTime),Y=C(c.renderEndTime||c.endTime);if(c.milestone&&(I+=.5*(C(c.endTime)-C(c.startTime))-.5*a,Y=I+a),c.vert)return C(c.startTime)+b;const W=this.getBBox().width;return W>Y-I?Y+W+1.5*i.leftPadding>v?I+b-5:Y+b+5:(Y-I)/2+I+b}).attr("y",function(c,I){return c.vert?i.gridLineStartPadding+f.length*(i.barHeight+i.barGap)+60:(I=c.order,I*w+i.barHeight/2+(i.fontSize/2-2)+x)}).attr("text-height",a).attr("class",function(c){const I=C(c.startTime);let Y=C(c.endTime);c.milestone&&(Y=I+a);const W=this.getBBox().width;let A="";c.classes.length>0&&(A=c.classes.join(" "));let R=0;for(const[mt,Mt]of S.entries())c.type===Mt&&(R=mt%i.numberSectionStyles);let V="";return c.active&&(c.crit?V="activeCritText"+R:V="activeText"+R),c.done?c.crit?V=V+" doneCritText"+R:V=V+" doneText"+R:c.crit&&(V=V+" critText"+R),c.milestone&&(V+=" milestoneText"),c.vert&&(V+=" vertText"),W>Y-I?Y+W+1.5*i.leftPadding>v?A+" taskTextOutsideLeft taskTextOutside"+R+" "+V:A+" taskTextOutsideRight taskTextOutside"+R+" "+V+" width-"+W:A+" taskText taskText"+R+" "+V+" width-"+W}),lt().securityLevel==="sandbox"){let c;c=Tt("#i"+e);const I=c.nodes()[0].contentDocument;$.filter(function(Y){return l.has(Y.id)}).each(function(Y){var W=I.querySelector("#"+CSS.escape(e+"-"+Y.id)),A=I.querySelector("#"+CSS.escape(e+"-"+Y.id+"-text"));const R=W.parentNode;var V=I.createElement("a");V.setAttribute("xlink:href",l.get(Y.id)),V.setAttribute("target","_top"),R.appendChild(V),V.appendChild(W),V.appendChild(A)})}}u(z,"drawRects");function G(g,w,x,b,a,m,v,f){if(v.length===0&&f.length===0)return;let F,s;for(const{startTime:Y,endTime:W}of m)(F===void 0||Y<F)&&(F=Y),(s===void 0||W>s)&&(s=W);if(!F||!s)return;if(X(s).diff(X(F),"year")>5){st.warn("The difference between the min and max time is more than 5 years. This will cause performance issues. Skipping drawing exclude days.");return}const $=n.db.getDateFormat(),l=[];let j=null,c=X(F);for(;c.valueOf()<=s;)n.db.isInvalidDate(c,$,v,f)?j?j.end=c:j={start:c,end:c}:j&&(l.push(j),j=null),c=c.add(1,"d");O.append("g").selectAll("rect").data(l).enter().append("rect").attr("id",Y=>e+"-exclude-"+Y.start.format("YYYY-MM-DD")).attr("x",Y=>C(Y.start.startOf("day"))+x).attr("y",i.gridLineStartPadding).attr("width",Y=>C(Y.end.endOf("day"))-C(Y.start.startOf("day"))).attr("height",a-w-i.gridLineStartPadding).attr("transform-origin",function(Y,W){return(C(Y.start)+x+.5*(C(Y.end)-C(Y.start))).toString()+"px "+(W*g+.5*a).toString()+"px"}).attr("class","exclude-range")}u(G,"drawExcludeDays");function H(g,w,x,b){if(x<=0||g>w)return 1/0;const a=w-g,m=X.duration({[b??"day"]:x}).asMilliseconds();return m<=0?1/0:Math.ceil(a/m)}u(H,"getEstimatedTickCount");function E(g,w,x,b){const a=n.db.getDateFormat(),m=n.db.getAxisFormat();let v;m?v=m:a==="D"?v="%d":v=i.axisFormat??"%Y-%m-%d";let f=or(C).tickSize(-b+w+i.gridLineStartPadding).tickFormat(Kt(v));const s=/^([1-9]\d*)(millisecond|second|minute|hour|day|week|month)$/.exec(n.db.getTickInterval()||i.tickInterval);if(s!==null){const $=parseInt(s[1],10);if(isNaN($)||$<=0)st.warn(`Invalid tick interval value: "${s[1]}". Skipping custom tick interval.`);else{const l=s[2],j=n.db.getWeekday()||i.weekday,c=C.domain(),I=c[0],Y=c[1],W=H(I,Y,$,l);if(W>$t)st.warn(`The tick interval "${$}${l}" would generate ${W} ticks, which exceeds the maximum allowed (${$t}). This may indicate an invalid date or time range. Skipping custom tick interval.`);else switch(l){case"millisecond":f.ticks(ie.every($));break;case"second":f.ticks(ne.every($));break;case"minute":f.ticks(re.every($));break;case"hour":f.ticks(ee.every($));break;case"day":f.ticks(te.every($));break;case"week":f.ticks(de[j].every($));break;case"month":f.ticks(Jt.every($));break}}}if(O.append("g").attr("class","grid").attr("transform","translate("+g+", "+(b-50)+")").call(f).selectAll("text").style("text-anchor","middle").attr("fill","#000").attr("stroke","none").attr("font-size",10).attr("dy","1em"),n.db.topAxisEnabled()||i.topAxis){let $=ar(C).tickSize(-b+w+i.gridLineStartPadding).tickFormat(Kt(v));if(s!==null){const l=parseInt(s[1],10);if(isNaN(l)||l<=0)st.warn(`Invalid tick interval value: "${s[1]}". Skipping custom tick interval.`);else{const j=s[2],c=n.db.getWeekday()||i.weekday,I=C.domain(),Y=I[0],W=I[1];if(H(Y,W,l,j)<=$t)switch(j){case"millisecond":$.ticks(ie.every(l));break;case"second":$.ticks(ne.every(l));break;case"minute":$.ticks(re.every(l));break;case"hour":$.ticks(ee.every(l));break;case"day":$.ticks(te.every(l));break;case"week":$.ticks(de[c].every(l));break;case"month":$.ticks(Jt.every(l));break}}}O.append("g").attr("class","grid").attr("transform","translate("+g+", "+w+")").call($).selectAll("text").style("text-anchor","middle").attr("fill","#000").attr("stroke","none").attr("font-size",10)}}u(E,"makeGrid");function p(g,w){let x=0;const b=Object.keys(D).map(a=>[a,D[a]]);O.append("g").selectAll("text").data(b).enter().append(function(a){const m=a[0].split(Le.lineBreakRegex),v=-(m.length-1)/2,f=h.createElementNS("http://www.w3.org/2000/svg","text");f.setAttribute("dy",v+"em");for(const[F,s]of m.entries()){const $=h.createElementNS("http://www.w3.org/2000/svg","tspan");$.setAttribute("alignment-baseline","central"),$.setAttribute("x","10"),F>0&&$.setAttribute("dy","1em"),$.textContent=s,f.appendChild($)}return f}).attr("x",10).attr("y",function(a,m){if(m>0)for(let v=0;v<m;v++)return x+=b[m-1][1],a[1]*g/2+x*g+w;else return a[1]*g/2+w}).attr("font-size",i.sectionFontSize).attr("class",function(a){for(const[m,v]of S.entries())if(a[0]===v)return"sectionTitle sectionTitle"+m%i.numberSectionStyles;return"sectionTitle"})}u(p,"vertLabels");function y(g,w,x,b){const a=n.db.getTodayMarker();if(a==="off")return;const m=O.append("g").attr("class","today"),v=new Date,f=m.append("line");f.attr("x1",C(v)+g).attr("x2",C(v)+g).attr("y1",i.titleTopMargin).attr("y2",b-i.titleTopMargin).attr("class","today"),a!==""&&f.attr("style",a.replace(/,/g,";"))}u(y,"drawToday");function L(g){const w={},x=[];for(let b=0,a=g.length;b<a;++b)Object.prototype.hasOwnProperty.call(w,g[b])||(w[g[b]]=!0,x.push(g[b]));return x}u(L,"checkUnique")},"draw"),vn={setConf:kn,draw:gn},pn=u(t=>`
  .mermaid-main-font {
        font-family: ${t.fontFamily};
  }

  .exclude-range {
    fill: ${t.excludeBkgColor};
  }

  .section {
    stroke: none;
    opacity: 0.2;
  }

  .section0 {
    fill: ${t.sectionBkgColor};
  }

  .section2 {
    fill: ${t.sectionBkgColor2};
  }

  .section1,
  .section3 {
    fill: ${t.altSectionBkgColor};
    opacity: 0.2;
  }

  .sectionTitle0 {
    fill: ${t.titleColor};
  }

  .sectionTitle1 {
    fill: ${t.titleColor};
  }

  .sectionTitle2 {
    fill: ${t.titleColor};
  }

  .sectionTitle3 {
    fill: ${t.titleColor};
  }

  .sectionTitle {
    text-anchor: start;
    font-family: ${t.fontFamily};
  }


  /* Grid and axis */

  .grid .tick {
    stroke: ${t.gridColor};
    opacity: 0.8;
    shape-rendering: crispEdges;
  }

  .grid .tick text {
    font-family: ${t.fontFamily};
    fill: ${t.textColor};
  }

  .grid path {
    stroke-width: 0;
  }


  /* Today line */

  .today {
    fill: none;
    stroke: ${t.todayLineColor};
    stroke-width: 2px;
  }


  /* Task styling */

  /* Default task */

  .task {
    stroke-width: 2;
  }

  .taskText {
    text-anchor: middle;
    font-family: ${t.fontFamily};
  }

  .taskTextOutsideRight {
    fill: ${t.taskTextDarkColor};
    text-anchor: start;
    font-family: ${t.fontFamily};
  }

  .taskTextOutsideLeft {
    fill: ${t.taskTextDarkColor};
    text-anchor: end;
  }


  /* Special case clickable */

  .task.clickable {
    cursor: pointer;
  }

  .taskText.clickable {
    cursor: pointer;
    fill: ${t.taskTextClickableColor} !important;
    font-weight: bold;
  }

  .taskTextOutsideLeft.clickable {
    cursor: pointer;
    fill: ${t.taskTextClickableColor} !important;
    font-weight: bold;
  }

  .taskTextOutsideRight.clickable {
    cursor: pointer;
    fill: ${t.taskTextClickableColor} !important;
    font-weight: bold;
  }


  /* Specific task settings for the sections*/

  .taskText0,
  .taskText1,
  .taskText2,
  .taskText3 {
    fill: ${t.taskTextColor};
  }

  .task0,
  .task1,
  .task2,
  .task3 {
    fill: ${t.taskBkgColor};
    stroke: ${t.taskBorderColor};
  }

  .taskTextOutside0,
  .taskTextOutside2
  {
    fill: ${t.taskTextOutsideColor};
  }

  .taskTextOutside1,
  .taskTextOutside3 {
    fill: ${t.taskTextOutsideColor};
  }


  /* Active task */

  .active0,
  .active1,
  .active2,
  .active3 {
    fill: ${t.activeTaskBkgColor};
    stroke: ${t.activeTaskBorderColor};
  }

  .activeText0,
  .activeText1,
  .activeText2,
  .activeText3 {
    fill: ${t.taskTextDarkColor} !important;
  }


  /* Completed task */

  .done0,
  .done1,
  .done2,
  .done3 {
    stroke: ${t.doneTaskBorderColor};
    fill: ${t.doneTaskBkgColor};
    stroke-width: 2;
  }

  .doneText0,
  .doneText1,
  .doneText2,
  .doneText3 {
    fill: ${t.taskTextDarkColor} !important;
  }

  /* Done task text displayed outside the bar sits against the diagram background,
     not against the done-task bar, so it must use the outside/contrast color. */
  .doneText0.taskTextOutsideLeft,
  .doneText0.taskTextOutsideRight,
  .doneText1.taskTextOutsideLeft,
  .doneText1.taskTextOutsideRight,
  .doneText2.taskTextOutsideLeft,
  .doneText2.taskTextOutsideRight,
  .doneText3.taskTextOutsideLeft,
  .doneText3.taskTextOutsideRight {
    fill: ${t.taskTextOutsideColor} !important;
  }


  /* Tasks on the critical line */

  .crit0,
  .crit1,
  .crit2,
  .crit3 {
    stroke: ${t.critBorderColor};
    fill: ${t.critBkgColor};
    stroke-width: 2;
  }

  .activeCrit0,
  .activeCrit1,
  .activeCrit2,
  .activeCrit3 {
    stroke: ${t.critBorderColor};
    fill: ${t.activeTaskBkgColor};
    stroke-width: 2;
  }

  .doneCrit0,
  .doneCrit1,
  .doneCrit2,
  .doneCrit3 {
    stroke: ${t.critBorderColor};
    fill: ${t.doneTaskBkgColor};
    stroke-width: 2;
    cursor: pointer;
    shape-rendering: crispEdges;
  }

  .milestone {
    transform: rotate(45deg) scale(0.8,0.8);
  }

  .milestoneText {
    font-style: italic;
  }
  .doneCritText0,
  .doneCritText1,
  .doneCritText2,
  .doneCritText3 {
    fill: ${t.taskTextDarkColor} !important;
  }

  /* Done-crit task text outside the bar — same reasoning as doneText above. */
  .doneCritText0.taskTextOutsideLeft,
  .doneCritText0.taskTextOutsideRight,
  .doneCritText1.taskTextOutsideLeft,
  .doneCritText1.taskTextOutsideRight,
  .doneCritText2.taskTextOutsideLeft,
  .doneCritText2.taskTextOutsideRight,
  .doneCritText3.taskTextOutsideLeft,
  .doneCritText3.taskTextOutsideRight {
    fill: ${t.taskTextOutsideColor} !important;
  }

  .vert {
    stroke: ${t.vertLineColor};
  }

  .vertText {
    font-size: 15px;
    text-anchor: middle;
    fill: ${t.vertLineColor} !important;
  }

  .activeCritText0,
  .activeCritText1,
  .activeCritText2,
  .activeCritText3 {
    fill: ${t.taskTextDarkColor} !important;
  }

  .titleText {
    text-anchor: middle;
    font-size: 18px;
    fill: ${t.titleColor||t.textColor};
    font-family: ${t.fontFamily};
  }
`,"getStyles"),Tn=pn,Dn={parser:Ir,db:mn,renderer:vn,styles:Tn};export{Dn as diagram};
